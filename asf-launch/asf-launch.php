<?php
/*
Plugin Name: ASF Website Launch
Description: Edit the new ASF website privately, then swap it in for the current site with one click. Old pages are kept as private pages, and the launch can be undone. Keep this plugin active after launching: it also redirects the old page addresses.
Author: Jenny Wu
Version: 1.1
Requires at least: 6.5
Requires PHP: 8.0
Update URI: false
Text Domain: asf-launch
*/

defined( 'ABSPATH' ) || exit;

const ASF_LAUNCH_THEME  = 'asf-theme';   // folder name of the new theme
const ASF_LAUNCH_OPTION = 'asf_launch';  // everything the plugin remembers
const ASF_LAUNCH_META   = 'asf_launch_preview'; // per person: 1 = looking at the new website

/* ── STATE ── */
// state: '' (not set up) → draft (new site is private) → live (new site is public)
function asf_launch_get( $key = null ) {
    $data = array_merge( [
        'state'  => '',
        'parent' => 0,    // private "New website" page holding the new pages until launch
        'home'   => 0,    // the new home page
        'slugs'  => [],   // new page ID => address its layout depends on
        'map'    => [],   // old page ID => where its address should lead after launch
        'backup' => null, // how the site looked right before launch; used by Undo
        'undone' => 0,    // when the launch was last undone
        'back'   => [],   // after an undo: new address => old address
    ], (array) get_option( ASF_LAUNCH_OPTION, [] ) );
    return null === $key ? $data : $data[ $key ];
}

function asf_launch_set( $changes ) {
    update_option( ASF_LAUNCH_OPTION, array_merge( asf_launch_get(), $changes ) );
}

function asf_launch_can_publish() {
    return current_user_can( 'switch_themes' ) && current_user_can( 'edit_others_pages' ) && current_user_can( 'publish_pages' );
}

// Page address => title. The addresses are what the theme uses to pick each page's layout.
function asf_launch_new_pages() {
    return [
        'home'                 => 'Home',
        'our-facility'         => 'Our Facility',
        'location-contact'     => 'Location & Contact',
        'benefits'             => 'Benefits',
        'coaching-team'        => 'Coaching Team',
        'which-program'        => 'Find the Right Program',
        'camp'                 => 'Camps',
        'recreational-classes' => 'Recreational Classes',
        'xcel'                 => 'Xcel / Advanced',
        'competitive-team'     => 'Competitive Team',
        'birthday'             => 'Birthday Parties',
        'gallery'              => 'Gallery',
    ];
}

// Where an old address can lead: a new page, or a tab on it
function asf_launch_targets() {
    $targets = [];
    foreach ( asf_launch_new_pages() as $slug => $title ) {
        $targets[ $slug ] = $title;
    }
    return $targets + [
        'camp#panel-summer'                    => 'Camps: Summer tab',
        'camp#panel-winter'                    => 'Camps: Winter tab',
        'camp#panel-marchbreak'                => 'Camps: March Break tab',
        'camp#panel-prepare'                   => 'Camps: Preparing for Camp tab',
        'recreational-classes#panel-summer'    => 'Recreational Classes: Summer tab',
        'recreational-classes#panel-preparing' => 'Recreational Classes: Preparing tab',
    ];
}

// Suggested destination for each page of the current ASF site; the client can change them on the screen
function asf_launch_suggested_target( $path ) {
    $known = [
        'home'                                                              => 'home',
        'about'                                                             => 'location-contact',
        'about/our-team'                                                    => 'coaching-team',
        'benefits/summer-camp-helps-build-childrens-interpersonal-skills'   => 'camp',
        'camps'                                                             => 'camp',
        'camps/march-break-camp'                                            => 'camp#panel-marchbreak',
        'camps/preparing-for-camp'                                          => 'camp#panel-prepare',
        'camps/winter-camp'                                                 => 'camp#panel-winter',
        'classes/advanced-xcel'                                             => 'xcel',
        'classes/recreational-gymnastics/preparing-for-class'               => 'recreational-classes#panel-preparing',
        'classes/summer-classes'                                            => 'recreational-classes#panel-summer',
    ];
    if ( isset( $known[ $path ] ) ) {
        return $known[ $path ];
    }
    $sections = [ 'about' => 'our-facility', 'benefits' => 'benefits', 'camps' => 'camp', 'classes' => 'recreational-classes' ];
    $first    = strtok( $path, '/' );
    if ( isset( $sections[ $first ] ) ) {
        return $sections[ $first ];
    }
    return array_key_exists( $path, asf_launch_new_pages() ) ? $path : 'home';
}

/* ── FINDING PAGES ── */
function asf_launch_query_pages( $args ) {
    return get_posts( array_merge( [
        'post_type'        => 'page',
        'post_status'      => [ 'publish', 'private', 'draft', 'pending', 'future' ],
        'numberposts'      => -1,
        'orderby'          => [ 'menu_order' => 'ASC', 'title' => 'ASC' ],
        'suppress_filters' => true,
    ], $args ) );
}

// The new website's pages while they're private (everything filed under "New website")
function asf_launch_draft_pages() {
    $parent = asf_launch_get( 'parent' );
    return $parent ? asf_launch_query_pages( [ 'post_parent' => $parent, 'orderby' => 'ID', 'order' => 'ASC' ] ) : [];
}

function asf_launch_is_draft_page( $post ) {
    $parent = (int) asf_launch_get( 'parent' );
    $post   = get_post( $post );
    return $parent && $post && 'page' === $post->post_type && ( $post->ID === $parent || in_array( $parent, get_post_ancestors( $post ), true ) );
}

// The current website's pages: every page that isn't part of the new website
function asf_launch_current_pages() {
    $skip = array_merge( [ (int) asf_launch_get( 'parent' ) ], wp_list_pluck( asf_launch_draft_pages(), 'ID' ) );
    return array_values( array_filter( asf_launch_query_pages( [] ), function ( $page ) use ( $skip ) {
        return ! in_array( $page->ID, $skip, true );
    } ) );
}

function asf_launch_map() {
    $map = asf_launch_get( 'map' );
    foreach ( asf_launch_current_pages() as $page ) {
        if ( ! isset( $map[ $page->ID ] ) ) {
            $map[ $page->ID ] = (int) get_option( 'wp_page_for_privacy_policy' ) === $page->ID ? 'keep' : asf_launch_suggested_target( get_page_uri( $page ) );
        }
    }
    return $map;
}

/* ── PRIVATE PREVIEW ──
   Until launch, a signed-in editor can switch between the current and the new website.
   Only that person sees the new theme; visitors always get the current site. */
function asf_launch_previewing() {
    return ! empty( $GLOBALS['asf_launch_previewing'] );
}

// Should this request show the new theme to this user? (Permission is checked separately, below.)
function asf_launch_wants_preview( $user_id ) {
    if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! $user_id ) {
        return false;
    }
    $action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';
    // Setting up needs the new theme's layouts; publishing and undoing must see the real settings
    $wanted = 'asf_launch_setup' === $action
        || ( 'draft' === asf_launch_get( 'state' ) && get_user_meta( $user_id, ASF_LAUNCH_META, true ) );
    if ( ! $wanted || in_array( $action, [ 'asf_launch_publish', 'asf_launch_undo' ], true ) || ! wp_get_theme( ASF_LAUNCH_THEME )->exists() ) {
        return false;
    }
    // Site-wide settings screens always work on the current site
    $screen = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
    return ! ( is_admin() && preg_match( '/^(themes|theme-install|theme-editor|site-editor|widgets|plugins|update|update-core|options(-[a-z]+)?)\.php$/', $screen ) );
}

function asf_launch_theme_name() {
    return ASF_LAUNCH_THEME;
}

/* Step 1, while plugins are still loading: some plugins (CoBlocks) check the theme only once, right as they
   load, and crash if it changes later. WordPress can't verify the sign-in this early, so the name in the
   sign-in cookie is only a hint. Step 2 does the real check and cancels the switch if it fails. */
$asf_launch_hint = ( function () {
    if ( ! defined( 'LOGGED_IN_COOKIE' ) || empty( $_COOKIE[ LOGGED_IN_COOKIE ] ) || ! is_string( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
        return false;
    }
    $user = WP_User::get_data_by( 'login', explode( '|', wp_unslash( $_COOKIE[ LOGGED_IN_COOKIE ] ) )[0] );
    return $user && asf_launch_wants_preview( (int) $user->ID );
} )();
if ( $asf_launch_hint ) {
    add_filter( 'pre_option_template', 'asf_launch_theme_name' );
    add_filter( 'pre_option_stylesheet', 'asf_launch_theme_name' );
}

// Step 2, before anything is shown: only a verified editor keeps the new theme
add_action( 'plugins_loaded', function () use ( $asf_launch_hint ) {
    if ( ! $asf_launch_hint ) {
        return;
    }
    if ( ! is_user_logged_in() || ! asf_launch_wants_preview( get_current_user_id() ) || ! current_user_can( 'edit_others_pages' ) ) {
        remove_filter( 'pre_option_template', 'asf_launch_theme_name' );
        remove_filter( 'pre_option_stylesheet', 'asf_launch_theme_name' );
        return;
    }
    $GLOBALS['asf_launch_previewing'] = true;
    add_filter( 'pre_option_show_on_front', function () { return 'page'; } );
    add_filter( 'pre_option_page_on_front', function () { return (int) asf_launch_get( 'home' ); } );
    add_filter( 'pre_option_page_for_posts', '__return_zero' );
}, 1 );

function asf_launch_set_preview( $on ) {
    update_user_meta( get_current_user_id(), ASF_LAUNCH_META, $on ? 1 : 0 );
}

// In preview, the new pages answer at their final addresses (/camp/ etc.), so menus and links work
add_action( 'parse_request', function ( $wp ) {
    if ( is_admin() || ! asf_launch_previewing() || ! $wp->request ) {
        return;
    }
    $page = get_page_by_path( get_page_uri( asf_launch_get( 'parent' ) ) . '/' . $wp->request );
    if ( $page && asf_launch_is_draft_page( $page ) ) {
        $wp->query_vars = [ 'page_id' => $page->ID ];
    }
} );
add_filter( 'redirect_canonical', function ( $url ) {
    return asf_launch_previewing() ? false : $url;
} );

add_action( 'template_redirect', function () {
    if ( 'draft' !== asf_launch_get( 'state' ) || ! is_page() || ! current_user_can( 'edit_others_pages' ) || ! asf_launch_is_draft_page( get_queried_object_id() ) ) {
        return;
    }
    nocache_headers();
    // Opening a new page (e.g. "View Page" in the editor) turns the preview on and uses its final address
    $page  = get_queried_object();
    $final = asf_launch_final_url( $page );
    $here  = strtok( $_SERVER['REQUEST_URI'], '?' );
    if ( ! is_preview() && ( ! asf_launch_previewing() || wp_parse_url( $final, PHP_URL_PATH ) !== $here ) ) {
        asf_launch_set_preview( true );
        wp_safe_redirect( $final );
        exit;
    }
}, 0 );

function asf_launch_final_url( $page ) {
    if ( (int) asf_launch_get( 'home' ) === $page->ID ) {
        return home_url( '/' );
    }
    $prefix = get_page_uri( asf_launch_get( 'parent' ) ) . '/';
    $path   = get_page_uri( $page );
    return home_url( user_trailingslashit( '/' . ( 0 === strpos( $path, $prefix ) ? substr( $path, strlen( $prefix ) ) : $path ) ) );
}

// The page editor always loads the design that page belongs to
add_action( 'load-post.php', function () {
    if ( 'draft' !== asf_launch_get( 'state' ) || empty( $_GET['post'] ) || 'page' !== get_post_type( (int) $_GET['post'] ) ) {
        return;
    }
    $needs_new = asf_launch_is_draft_page( (int) $_GET['post'] );
    if ( $needs_new !== asf_launch_previewing() ) {
        asf_launch_set_preview( $needs_new );
        $on = (bool) get_user_meta( get_current_user_id(), ASF_LAUNCH_META, true );
        if ( $on === $needs_new && empty( $_GET['asf_switched'] ) ) {
            wp_safe_redirect( add_query_arg( 'asf_switched', 1 ) );
            exit;
        }
    }
} );

// New pages can't go public one at a time before launch, even if someone clicks "Publish" on one
add_filter( 'wp_insert_post_data', function ( $data, $postarr ) {
    if ( 'draft' !== asf_launch_get( 'state' ) || ! empty( $GLOBALS['asf_launch_working'] ) || 'page' !== $data['post_type'] || 'trash' === $data['post_status'] ) {
        return $data;
    }
    $parent = (int) asf_launch_get( 'parent' );
    $id     = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
    $is_new = $id && asf_launch_is_draft_page( $id );
    if ( $is_new && $id !== $parent && ! $data['post_parent'] ) {
        $data['post_parent'] = $parent;
    }
    if ( ( $is_new || ( $parent && (int) $data['post_parent'] === $parent ) ) && in_array( $data['post_status'], [ 'publish', 'future' ], true ) ) {
        $data['post_status']   = 'private';
        $data['post_password'] = '';
    }
    return $data;
}, 20, 2 );

// Each new page's layout depends on its address (/camp/ etc.), so the address can't be changed by accident
add_filter( 'wp_insert_post_data', function ( $data, $postarr ) {
    $slugs = asf_launch_get( 'slugs' );
    $id    = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
    if ( isset( $slugs[ $id ] ) && empty( $GLOBALS['asf_launch_working'] ) && 'trash' !== $data['post_status'] ) {
        $data['post_name'] = $slugs[ $id ];
    }
    return $data;
}, 25, 2 );

// These Customizer settings belong to the whole site, so they'd change the current site right away
add_action( 'customize_register', function ( $wp_customize ) {
    if ( asf_launch_previewing() ) {
        $wp_customize->remove_section( 'static_front_page' );
        foreach ( [ 'blogname', 'blogdescription', 'site_icon' ] as $control ) {
            $wp_customize->remove_control( $control );
        }
    }
}, 100 );

add_action( 'admin_bar_menu', function ( $bar ) {
    if ( 'draft' !== asf_launch_get( 'state' ) || ! current_user_can( 'edit_others_pages' ) ) {
        return;
    }
    $on = asf_launch_previewing();
    $bar->add_node( [
        'id'    => 'asf-launch',
        'title' => $on ? 'Viewing: NEW website (only you can see it)' : 'Viewing: current website',
        'href'  => admin_url( 'admin.php?page=asf-launch' ),
    ] );
    $bar->add_node( [
        'id'     => 'asf-launch-switch',
        'parent' => 'asf-launch',
        'title'  => $on ? 'Switch to the current website' : 'Switch to the new website',
        'href'   => asf_launch_action_url( 'asf_launch_view', [ 'new' => $on ? 0 : 1 ] ),
    ] );
}, 90 );

/* ── ACTIONS ── */
function asf_launch_action_url( $action, $args = [] ) {
    return wp_nonce_url( add_query_arg( [ 'action' => $action ] + $args, admin_url( 'admin-post.php' ) ), $action );
}

function asf_launch_done( $message, $error = false ) {
    set_transient( 'asf_launch_notice_' . get_current_user_id(), [ $message, $error ], 60 );
    wp_safe_redirect( admin_url( 'admin.php?page=asf-launch' ) );
    exit;
}

function asf_launch_check( $action, $allowed ) {
    if ( ! $allowed ) {
        wp_die( 'Sorry, only an administrator can do this.', '', [ 'response' => 403 ] );
    }
    check_admin_referer( $action );
}

add_action( 'admin_post_asf_launch_view', function () {
    asf_launch_check( 'asf_launch_view', current_user_can( 'edit_others_pages' ) );
    asf_launch_set_preview( ! empty( $_GET['new'] ) );
    wp_safe_redirect( home_url( '/' ) );
    exit;
} );

// Step 1: create the new pages (private) and the new theme's menus
add_action( 'admin_post_asf_launch_setup', function () {
    asf_launch_check( 'asf_launch_setup', asf_launch_can_publish() );
    if ( '' !== asf_launch_get( 'state' ) ) {
        asf_launch_done( 'The new website is already set up.' );
    }
    if ( ! asf_launch_previewing() || ! function_exists( 'asf_create_default_menus' ) ) {
        asf_launch_done( 'Upload the ASF Gymnastics theme first (Appearance, Themes, Add New). Do not activate it.', true );
    }
    $registry = WP_Block_Patterns_Registry::get_instance();
    foreach ( array_keys( asf_launch_new_pages() ) as $slug ) {
        if ( ! $registry->is_registered( "asf/$slug-page" ) ) {
            asf_launch_done( "The theme is missing the layout for \"$slug\". Upload the latest version of the theme.", true );
        }
    }
    kses_remove_filters();
    $created = [];
    $parent  = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'private', 'post_title' => 'New website', 'post_name' => 'new-website' ], true );
    $failed  = is_wp_error( $parent );
    if ( ! $failed ) {
        $created['parent'] = $parent;
        foreach ( asf_launch_new_pages() as $slug => $title ) {
            $id = wp_insert_post( wp_slash( [
                'post_type'      => 'page',
                'post_status'    => 'private',
                'post_parent'    => $parent,
                'post_title'     => $title,
                'post_name'      => $slug,
                'post_content'   => $registry->get_registered( "asf/$slug-page" )['content'],
                'comment_status' => 'closed',
                'ping_status'    => 'closed',
            ] ), true );
            if ( is_wp_error( $id ) ) {
                $failed = true;
                break;
            }
            $created[ $slug ] = $id;
        }
    }
    if ( $failed ) {
        foreach ( $created as $id ) {
            wp_delete_post( $id, true ); // only pages this click created a moment ago
        }
        asf_launch_done( 'WordPress could not create the new pages, so nothing was changed. Please try again.', true );
    }
    asf_create_default_menus();
    asf_launch_set( [ 'state' => 'draft', 'parent' => $created['parent'], 'home' => $created['home'], 'slugs' => array_flip( array_diff_key( $created, [ 'parent' => 0 ] ) ) ] );
    asf_launch_set_preview( true );
    asf_launch_done( 'The new website is ready to edit. Visitors still see the current site.' );
} );

function asf_launch_save_map() {
    $targets = asf_launch_targets();
    $map     = asf_launch_map();
    $posted  = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? wp_unslash( $_POST['map'] ) : [];
    foreach ( $posted as $id => $target ) {
        if ( isset( $map[ (int) $id ] ) && ( 'keep' === $target || isset( $targets[ $target ] ) ) ) {
            $map[ (int) $id ] = $target;
        }
    }
    asf_launch_set( [ 'map' => $map ] );
}

add_action( 'admin_post_asf_launch_save', function () {
    asf_launch_check( 'asf_launch_form', asf_launch_can_publish() );
    if ( 'draft' === asf_launch_get( 'state' ) ) {
        asf_launch_save_map();
    }
    asf_launch_done( 'Choices saved.' );
} );

/* ── PUBLISH AND UNDO ── */
// Moves a page (or renames a media item) without touching its content or dates
function asf_launch_move_page( $id, $changes ) {
    $old  = get_post( $id );
    $keep = function ( $data, $postarr ) use ( $id, $old, $changes ) {
        // Saving can also store a revision, which is a different post
        if ( (int) ( $postarr['ID'] ?? 0 ) === $id ) {
            foreach ( [ 'post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt' ] as $date ) {
                $data[ $date ] = $old->$date;
            }
            if ( 'attachment' === $old->post_type && isset( $changes['post_name'] ) ) {
                $data['post_name'] = $changes['post_name'];
            }
        }
        return $data;
    };
    add_filter( 'wp_insert_post_data', $keep, 30, 2 );
    add_filter( 'wp_insert_attachment_data', $keep, 30, 2 );
    $result = wp_update_post( wp_slash( [ 'ID' => $id ] + $changes ), true );
    remove_filter( 'wp_insert_post_data', $keep, 30 );
    remove_filter( 'wp_insert_attachment_data', $keep, 30 );
    if ( is_wp_error( $result ) ) {
        throw new Exception( get_the_title( $id ) . ': ' . $result->get_error_message() );
    }
}

function asf_launch_switch_theme( $stylesheet ) {
    if ( get_option( 'stylesheet' ) === $stylesheet ) {
        return;
    }
    switch_theme( $stylesheet );
    // Otherwise WordPress puts the previous theme's main menu into this theme's menu spot
    delete_option( 'theme_switch_menu_locations' );
}

function asf_launch_begin() {
    if ( ! add_option( 'asf_launch_lock', time(), '', false ) ) {
        if ( time() - (int) get_option( 'asf_launch_lock' ) < 300 ) {
            asf_launch_done( 'Already working on it. Please wait a minute, then reload this page.', true );
        }
        update_option( 'asf_launch_lock', time() );
    }
    $GLOBALS['asf_launch_working'] = true;
    ignore_user_abort( true );
    if ( function_exists( 'set_time_limit' ) ) {
        set_time_limit( 300 );
    }
    kses_remove_filters(); // moving a page must never alter what's in it
}

/* GoDaddy keeps a copy of every public page and clears it after a change, but only so many times in five
   minutes. Past that limit visitors would keep getting the previous website. */
function asf_launch_cache_busy() {
    if ( empty( $GLOBALS['wpaas_cache_class'] ) || ! defined( '\WPaaS\Cache_V2::MAX_BAN_LIMIT' ) ) {
        return false; // not on GoDaddy
    }
    $v2     = is_callable( [ '\WPaaS\Plugin', 'is_wpaas_v2' ] ) && \WPaaS\Plugin::is_wpaas_v2();
    $recent = array_filter( (array) get_option( 'wpaas_cache_cnt', [] ), function ( $time ) { return $time > time() - 300; } );
    return count( $recent ) >= \WPaaS\Cache_V2::MAX_BAN_LIMIT * ( $v2 ? 2 : 1 );
}

add_action( 'asf_launch_clear_cache', function () {
    if ( isset( $GLOBALS['wpaas_cache_class'] ) && is_callable( [ $GLOBALS['wpaas_cache_class'], 'do_ban' ] ) ) {
        $GLOBALS['wpaas_cache_class']->do_ban();
    }
} );

function asf_launch_finish() {
    delete_option( 'asf_launch_lock' );
    flush_rewrite_rules();
    wp_cache_flush();
}

add_action( 'admin_post_asf_launch_publish', function () {
    asf_launch_check( 'asf_launch_form', asf_launch_can_publish() );
    if ( 'draft' !== asf_launch_get( 'state' ) ) {
        asf_launch_done( 'The new website is already published.' );
    }
    $home = get_post( asf_launch_get( 'home' ) );
    if ( ! wp_get_theme( ASF_LAUNCH_THEME )->exists() || is_wp_error( validate_theme_requirements( ASF_LAUNCH_THEME ) ) ) {
        asf_launch_done( 'The new theme is missing or does not work with this version of WordPress. Nothing was changed.', true );
    }
    $missing = array_diff( asf_launch_get( 'slugs' ), wp_list_pluck( asf_launch_draft_pages(), 'post_name' ) );
    if ( $home && $missing ) {
        $titles = array_intersect_key( asf_launch_new_pages(), array_flip( $missing ) );
        asf_launch_done( 'Some new pages are missing or in the trash: ' . implode( ', ', $titles ) . '. Restore them first (Pages, Trash). Nothing was changed.', true );
    }
    if ( ! $home || 'trash' === $home->post_status ) {
        asf_launch_done( 'The new Home page is in the trash. Restore it first. Nothing was changed.', true );
    }
    if ( asf_launch_cache_busy() ) {
        asf_launch_done( 'A lot was changed in the last few minutes, so GoDaddy can’t refresh the public site just yet. Wait five minutes without saving anything, then publish. Nothing was changed.', true );
    }
    asf_launch_save_map();
    // A page that stays public can't sit at an address one of the new pages needs
    $needed = wp_list_pluck( asf_launch_draft_pages(), 'post_name' );
    $keeping = asf_launch_map();
    foreach ( asf_launch_current_pages() as $page ) {
        $at_root = ! $page->post_parent || 'keep' !== ( $keeping[ $page->post_parent ] ?? 'keep' );
        if ( 'keep' === $keeping[ $page->ID ] && $at_root && in_array( $page->post_name, $needed, true ) ) {
            asf_launch_done( sprintf( 'The current page "%s" uses an address the new website needs, so it can’t stay public. Pick where its links should go instead. Nothing was published.', $page->post_title ), true );
        }
    }
    asf_launch_begin();
    if ( asf_launch_get( 'backup' ) ) {
        asf_launch_restore(); // an earlier publish was cut off (e.g. a hosting timeout): start again from the original
    }

    // Remember exactly how the current site is set up before changing anything
    $current = asf_launch_current_pages();
    $map     = asf_launch_map();
    $backup  = [ 'time' => time(), 'archive' => 0, 'pages' => [], 'new' => [], 'media' => [], 'redirects' => [], 'options' => [] ];
    foreach ( [ 'stylesheet', 'show_on_front', 'page_on_front', 'page_for_posts', 'sidebars_widgets' ] as $option ) {
        $backup['options'][ $option ] = get_option( $option );
    }
    foreach ( $current as $page ) {
        // The password too: WordPress removes it when a page becomes private
        $backup['pages'][ $page->ID ] = [ 'post_status' => $page->post_status, 'post_parent' => $page->post_parent, 'post_name' => $page->post_name, 'post_password' => $page->post_password ];
        if ( 'publish' === $page->post_status ) {
            $backup['redirects'][ get_page_uri( $page ) ] = 'keep' === $map[ $page->ID ] ? $page->ID : $map[ $page->ID ];
        }
    }
    foreach ( asf_launch_draft_pages() as $page ) {
        $backup['new'][ $page->ID ] = $page->post_status;
    }
    // Media Library items also take up addresses (a photo titled "Camp" sits at /camp/)
    foreach ( get_posts( [ 'post_type' => 'attachment', 'post_status' => 'any', 'post_parent' => 0, 'post_name__in' => $needed, 'numberposts' => -1 ] ) as $item ) {
        $backup['media'][ $item->ID ] = $item->post_name;
    }
    asf_launch_set( [ 'backup' => $backup ] );

    try {
        $archive = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'private', 'post_title' => 'Old website', 'post_name' => 'old-website', 'comment_status' => 'closed' ], true );
        if ( is_wp_error( $archive ) ) {
            throw new Exception( $archive->get_error_message() );
        }
        $backup['archive'] = $archive;
        asf_launch_set( [ 'backup' => $backup ] );

        // File the old pages away first, so their addresses are free for the new ones
        foreach ( $current as $page ) {
            if ( 'keep' === $map[ $page->ID ] ) {
                $parent_goes = $page->post_parent && 'keep' !== ( $map[ $page->post_parent ] ?? 'keep' );
                if ( $parent_goes ) {
                    asf_launch_move_page( $page->ID, [ 'post_parent' => 0 ] );
                }
                continue;
            }
            $changes = [];
            if ( ! $page->post_parent || 'keep' === ( $map[ $page->post_parent ] ?? 'keep' ) ) {
                $changes['post_parent'] = $archive;
            }
            if ( in_array( $page->post_status, [ 'publish', 'future' ], true ) ) {
                $changes['post_status'] = 'private';
            }
            if ( $changes ) {
                asf_launch_move_page( $page->ID, $changes );
            }
        }
        foreach ( $backup['media'] as $id => $name ) {
            asf_launch_move_page( $id, [ 'post_name' => $name . '-media' ] );
        }
        foreach ( asf_launch_draft_pages() as $page ) {
            asf_launch_move_page( $page->ID, [
                'post_parent' => 0,
                'post_name'   => $page->post_name,
                'post_status' => 'private' === $page->post_status ? 'publish' : $page->post_status,
            ] );
            if ( get_post( $page->ID )->post_name !== $page->post_name ) {
                throw new Exception( sprintf( 'Something else on the site already uses the address "%s".', $page->post_name ) );
            }
        }
        update_option( 'show_on_front', 'page' );
        update_option( 'page_on_front', $home->ID );
        update_option( 'page_for_posts', 0 );
        asf_launch_switch_theme( ASF_LAUNCH_THEME );
        asf_launch_set( [ 'state' => 'live' ] );
    } catch ( Throwable $e ) {
        asf_launch_restore();
        asf_launch_finish();
        asf_launch_done( 'Publishing stopped and the current site was put back. Problem: ' . $e->getMessage(), true );
    }
    asf_launch_finish();
    asf_launch_done( 'Your new website is live!' );
} );

// Puts everything back from the backup; safe to run even if publishing stopped halfway
function asf_launch_restore() {
    $backup = asf_launch_get( 'backup' );
    $parent = asf_launch_get( 'parent' );
    foreach ( $backup['new'] as $id => $status ) {
        $page = get_post( $id );
        if ( $page && 'trash' !== $page->post_status ) {
            asf_launch_move_page( $id, [ 'post_parent' => $parent, 'post_status' => $status ] );
        }
    }
    foreach ( $backup['media'] as $id => $name ) {
        if ( get_post( $id ) ) {
            asf_launch_move_page( $id, [ 'post_name' => $name ] );
        }
    }
    foreach ( $backup['pages'] as $id => $was ) {
        $page = get_post( $id );
        if ( $page && 'trash' !== $page->post_status ) {
            asf_launch_move_page( $id, $was );
        }
    }
    foreach ( [ 'show_on_front', 'page_on_front', 'page_for_posts' ] as $option ) {
        update_option( $option, $backup['options'][ $option ] );
    }
    if ( get_option( 'stylesheet' ) !== $backup['options']['stylesheet'] ) {
        asf_launch_switch_theme( $backup['options']['stylesheet'] );
        // Put the widgets back where they were, and stop WordPress from rearranging them on the next page load
        delete_option( 'theme_switched' );
        remove_theme_mod( 'sidebars_widgets' );
        update_option( 'sidebars_widgets', $backup['options']['sidebars_widgets'] );
    }
    // Only the empty "Old website" folder page; if someone added pages under it, it stays
    if ( $backup['archive'] && ! asf_launch_query_pages( [ 'post_parent' => $backup['archive'] ] ) ) {
        wp_trash_post( $backup['archive'] );
    }
    // Anyone sent to a new address while the site was live gets the matching old page instead
    $back = [];
    foreach ( $backup['redirects'] as $old => $to ) {
        $slug = is_string( $to ) ? strtok( $to, '#' ) : '';
        if ( $slug && 'home' !== $slug && ( ! isset( $back[ $slug ] ) || substr_count( $old, '/' ) < substr_count( $back[ $slug ], '/' ) ) ) {
            $back[ $slug ] = $old;
        }
    }
    asf_launch_set( [ 'state' => 'draft', 'backup' => null, 'undone' => time(), 'back' => $back ] );
}

add_action( 'admin_post_asf_launch_undo', function () {
    asf_launch_check( 'asf_launch_undo', asf_launch_can_publish() );
    $backup = asf_launch_get( 'backup' );
    if ( ! $backup ) {
        asf_launch_done( 'There is nothing to undo.' );
    }
    if ( ! wp_get_theme( $backup['options']['stylesheet'] )->exists() ) {
        asf_launch_done( 'The old theme has been deleted. Install it again, then click Undo.', true );
    }
    asf_launch_begin();
    $busy = asf_launch_cache_busy();
    try {
        asf_launch_restore();
    } catch ( Throwable $e ) {
        asf_launch_finish();
        asf_launch_done( 'Undo stopped partway. Click it again to continue. Problem: ' . $e->getMessage(), true );
    }
    asf_launch_finish();
    if ( $busy ) {
        wp_schedule_single_event( time() + 330, 'asf_launch_clear_cache' );
    }
    asf_launch_done( 'The old website is back. Your new pages are private again, with all your edits kept.' . ( $busy ? ' GoDaddy is still catching up, so visitors may see the new site for about five more minutes. Please don’t save anything until then.' : '' ) );
} );

/* ── REDIRECTS (after launch) ── */
// Old addresses lead to their new page. Temporary (302) for two weeks so Undo stays clean, then permanent (301).
// GoDaddy lets browsers remember redirects for a month. Without the "v" in each new address, someone who followed
// /camp/ to /camps/ before a launch (or the other way, before an undo) could be sent back and forth forever.
add_action( 'template_redirect', function () {
    $live   = 'live' === asf_launch_get( 'state' );
    $backup = asf_launch_get( 'backup' );
    if ( ! $live && ( ! asf_launch_get( 'back' ) || asf_launch_previewing() || ! is_404() ) ) {
        return;
    }
    $path   = trim( rawurldecode( (string) wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) ), '/' );
    $base   = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
    if ( $base && 0 === strpos( $path, $base . '/' ) ) {
        $path = substr( $path, strlen( $base ) + 1 );
    }
    if ( ! $live ) {
        $back = asf_launch_get( 'back' );
        if ( isset( $back[ $path ] ) ) {
            wp_safe_redirect( add_query_arg( 'v', asf_launch_get( 'undone' ), home_url( user_trailingslashit( $back[ $path ] ) ) ), 302 );
            exit;
        }
        return;
    }
    if ( ! isset( $backup['redirects'][ $path ] ) ) {
        return;
    }
    // A page lives at this address now (e.g. /benefits/). Not just "is it a 404": WordPress sends some deep unknown addresses to the home page
    if ( is_page() && get_page_uri( get_queried_object_id() ) === $path && ! is_front_page() ) {
        return;
    }
    $to = $backup['redirects'][ $path ];
    if ( is_int( $to ) ) {
        $url = 'publish' === get_post_status( $to ) ? get_permalink( $to ) : '';
    } else {
        [ $slug, $tab ] = array_pad( explode( '#', $to, 2 ), 2, '' );
        $page = 'home' === $slug ? null : get_page_by_path( $slug );
        $url  = $page && 'publish' === $page->post_status ? get_permalink( $page ) : home_url( '/' );
        $url .= $tab && $page ? '#' . $tab : '';
    }
    if ( $url ) {
        $url = add_query_arg( 'v', $backup['time'], $url );
        wp_safe_redirect( $url, time() - $backup['time'] > 14 * DAY_IN_SECONDS ? 301 : 302 );
        exit;
    }
}, 1 );

/* ── ADMIN SCREEN ── */
add_action( 'admin_menu', function () {
    add_menu_page( 'New Website', 'New Website', 'edit_others_pages', 'asf-launch', 'asf_launch_screen', 'dashicons-admin-home', 3 );
} );

add_action( 'admin_notices', function () {
    $screen = get_current_screen();
    if ( 'draft' === asf_launch_get( 'state' ) && $screen && 'themes' === $screen->id ) {
        echo '<div class="notice notice-warning"><p>Please don’t activate the ASF Gymnastics theme here. To launch the new site, use <a href="' . esc_url( admin_url( 'admin.php?page=asf-launch' ) ) . '">New Website → Publish</a>, which also swaps the pages.</p></div>';
    }
} );

function asf_launch_screen() {
    require __DIR__ . '/screen.php';
}
