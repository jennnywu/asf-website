<?php
/**
 * Gallery page: block markup builders used by patterns/gallery-page.php.
 * A photo's category is the "cat-<name>" token in its Additional CSS class
 * (e.g. "gallery-item cat-camps"); assets/js/pages/gallery.js reads it.
 */

// One filter button (core/button). $filter is the category name; "all" shows everything.
function asf_gallery_filter_button( $label, $filter ) {
    $out  = '<!-- wp:button {"metadata":{"name":"Filter: ' . esc_attr( $label ) . '"},"className":"filter-btn"} -->' . "\n";
    $out .= '<div class="wp-block-button filter-btn"><a class="wp-block-button__link wp-element-button" href="#' . esc_attr( $filter ) . '">' . esc_html( $label ) . '</a></div>' . "\n";
    $out .= '<!-- /wp:button -->' . "\n\n";
    return $out;
}

// One photo (core/image) in category $cat.
function asf_gallery_photo( $src, $alt, $cat ) {
    $cls  = 'gallery-item cat-' . $cat;
    $out  = '<!-- wp:image {"sizeSlug":"full","metadata":{"name":"Photo"},"className":"' . $cls . '"} -->' . "\n";
    $out .= '<figure class="wp-block-image size-full ' . $cls . '"><img src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '"/></figure>' . "\n";
    $out .= '<!-- /wp:image -->' . "\n\n";
    return $out;
}

// Editor tools for adding photos and choosing their category
function asf_gallery_editor_script() {
    if ( 'gallery' !== asf_current_page_slug() ) {
        return;
    }
    [ $url, $ver ] = asf_asset( 'assets/js/gallery-editor.js' );
    wp_enqueue_script( 'asf-gallery-editor', $url, [ 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-compose', 'wp-data', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-notices', 'wp-plugins' ], $ver, true );
}
add_action( 'enqueue_block_editor_assets', 'asf_gallery_editor_script' );
