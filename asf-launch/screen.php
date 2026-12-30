<?php
/* The "New Website" screen in the dashboard (loaded by asf_launch_screen) */
defined( 'ABSPATH' ) || exit;

$state       = asf_launch_get( 'state' );
$backup      = asf_launch_get( 'backup' );
$can_publish = asf_launch_can_publish();
$has_theme   = wp_get_theme( ASF_LAUNCH_THEME )->exists();
$notice_key  = 'asf_launch_notice_' . get_current_user_id();
$notice      = get_transient( $notice_key );
delete_transient( $notice_key );
?>
<style>
.asf-launch{max-width:960px}
.asf-launch .card{max-width:none;padding:20px 24px;margin-top:20px}
.asf-launch .card h2{margin-top:0}
.asf-launch .status{display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;background:#fcf0ee;color:#9b2616}
.asf-launch .status.live{background:#e6f4ea;color:#1e6b34}
.asf-launch .button-hero{margin-right:8px}
.asf-launch .publish{background:#a93d2b;border-color:#a93d2b;color:#fff}
.asf-launch .publish:hover,.asf-launch .publish:focus{background:#9b2616;border-color:#9b2616;color:#fff}
.asf-launch td{vertical-align:middle}
.asf-launch select{max-width:100%}
.asf-launch summary{cursor:pointer;font-weight:600;padding:4px 0}
.asf-launch li{margin-bottom:6px}
</style>
<div class="wrap asf-launch">
<h1>New Website</h1>

<?php if ( $notice ) : ?>
<div class="notice <?php echo $notice[1] ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $notice[0] ); ?></p></div>
<?php endif; ?>

<?php if ( '' === $state ) : /* ── NOT SET UP ── */ ?>
<div class="card">
  <h2>Set up the new website</h2>
  <p>This creates the new pages as private pages. Visitors keep seeing the current site, and nothing on it changes.</p>
  <?php if ( ! $has_theme ) : ?>
  <p><strong>First:</strong> upload the ASF Gymnastics theme in Appearance → Themes → Add New. Don’t activate it.</p>
  <?php elseif ( $can_publish ) : ?>
  <p><a class="button button-primary button-hero" href="<?php echo esc_url( asf_launch_action_url( 'asf_launch_setup' ) ); ?>">Set up the new website</a></p>
  <?php else : ?>
  <p>Please ask an administrator to do this step.</p>
  <?php endif; ?>
</div>

<?php elseif ( 'draft' === $state ) : /* ── EDITING PRIVATELY ── */ ?>
<?php if ( $backup && $can_publish ) : ?>
<form class="card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
  <?php wp_nonce_field( 'asf_launch_undo' ); ?>
  <h2>Publishing was interrupted</h2>
  <p>The server stopped before it finished, so the current site may be incomplete. Put it back first, then try again.</p>
  <button class="button button-primary" name="action" value="asf_launch_undo">Put the current website back</button>
</form>
<?php endif; ?>
<div class="card">
  <p><span class="status">Private</span> &nbsp;Only signed-in editors can see the new website. Visitors still see the current one.</p>
  <h2>1. Edit your pages</h2>
  <table class="widefat striped">
    <thead><tr><th>Page</th><th>Last edited</th><th></th></tr></thead>
    <tbody>
    <?php foreach ( asf_launch_draft_pages() as $page ) : ?>
      <tr>
        <td><strong><?php echo esc_html( $page->post_title ); ?></strong></td>
        <td><?php echo esc_html( get_the_modified_date( '', $page ) ); ?></td>
        <td><a class="button" href="<?php echo esc_url( get_edit_post_link( $page->ID ) ); ?>">Edit</a> <a class="button" href="<?php echo esc_url( (int) asf_launch_get( 'home' ) === $page->ID ? asf_launch_action_url( 'asf_launch_view', [ 'new' => 1 ] ) : get_permalink( $page ) ); ?>" target="_blank">View</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ( current_user_can( 'edit_theme_options' ) ) : ?>
  <?php if ( asf_launch_previewing() ) : ?>
  <p>
    <a class="button" href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>">Edit menu links</a>
    <a class="button" href="<?php echo esc_url( admin_url( 'customize.php?autofocus[section]=asf_contact' ) ); ?>">Edit sidebar, footer and hours</a>
  </p>
  <?php else : ?>
  <p>You’re viewing the current website. <a href="<?php echo esc_url( asf_launch_action_url( 'asf_launch_view', [ 'new' => 1 ] ) ); ?>">Switch to the new website</a> to edit its menus, sidebar and footer.</p>
  <?php endif; ?>
  <?php endif; ?>
</div>

<div class="card">
  <h2>2. Look it over</h2>
  <p>Browse the whole new site exactly as it will look. You can switch back at any time from the black bar at the top.</p>
  <p><a class="button button-hero" href="<?php echo esc_url( asf_launch_action_url( 'asf_launch_view', [ 'new' => 1 ] ) ); ?>">Preview the new website</a></p>
</div>

<?php if ( $can_publish ) : $map = asf_launch_map(); ?>
<form class="card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
  <?php wp_nonce_field( 'asf_launch_form' ); ?>
  <h2>3. Publish</h2>
  <p>One click makes the new website public and files every current page away under a private “Old website” page. Nothing is deleted, and you can undo it.</p>
  <p>
    <button class="button button-hero publish" name="action" value="asf_launch_publish" onclick="return confirm('Make the new website public now? Your current pages will be kept privately, and you can undo this.')">Publish the new website</button>
  </p>
  <details>
    <summary>What happens to each current page (already filled in; change it only if you want to)</summary>
    <p>Visitors using an old link are sent to the page you pick here. Choose “Keep it public” for any page that should stay on the site as it is.</p>
    <table class="widefat striped">
      <thead><tr><th>Current page</th><th>Old links will go to</th></tr></thead>
      <tbody>
      <?php foreach ( asf_launch_current_pages() as $page ) : if ( 'publish' !== $page->post_status ) { continue; } ?>
        <tr>
          <td><strong><?php echo esc_html( $page->post_title ); ?></strong><br><code>/<?php echo esc_html( get_page_uri( $page ) ); ?>/</code></td>
          <td><select name="map[<?php echo (int) $page->ID; ?>]" aria-label="<?php echo esc_attr( 'Destination for ' . $page->post_title ); ?>">
            <?php foreach ( [ 'keep' => 'Keep it public' ] + asf_launch_targets() as $value => $label ) : ?>
            <option value="<?php echo esc_attr( $value ); ?>"<?php selected( $map[ $page->ID ], $value ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
          </select></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p><button class="button" name="action" value="asf_launch_save">Save choices without publishing</button></p>
  </details>
</form>
<?php endif; ?>

<?php else : /* ── LIVE ── */ ?>
<div class="card">
  <p><span class="status live">Live</span> &nbsp;The new website has been public since <?php echo esc_html( wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $backup['time'] ) ); ?>.</p>
  <p>
    <a class="button button-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank">View the website</a>
    <a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>">Edit pages</a>
  </p>
  <p>If visitors still see the old site, clear the hosting cache. Keep this plugin active so old links keep working.</p>
</div>
<div class="card">
  <h2>Your old website</h2>
  <p>Every old page is kept here. Only signed-in editors can open them. They now appear in the new design, so they’ll look plainer than before, but all their content is there.</p>
  <details>
    <summary>Show the old pages</summary>
    <table class="widefat striped">
      <tbody>
      <?php foreach ( $backup['pages'] as $id => $was ) : $page = get_post( $id ); if ( ! $page || 'private' !== $page->post_status ) { continue; } ?>
        <tr>
          <td><strong><?php echo esc_html( $page->post_title ); ?></strong></td>
          <td><a class="button" href="<?php echo esc_url( get_permalink( $page ) ); ?>" target="_blank">View</a> <a class="button" href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>">Edit</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </details>
</div>
<?php if ( $can_publish ) : ?>
<form class="card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
  <?php wp_nonce_field( 'asf_launch_undo' ); ?>
  <h2>Go back to the old website</h2>
  <p>This brings back the old design, pages and addresses. The new pages become private again, with all your edits kept, so you can publish them later.</p>
  <button class="button" name="action" value="asf_launch_undo" onclick="return confirm('Bring back the old website now? You can publish the new one again later.')">Undo: bring back the old website</button>
</form>
<?php endif; ?>
<?php endif; ?>

<?php if ( '' !== $state ) : ?>
<div class="card">
  <h2>How to edit a page</h2>
  <ul>
    <li><strong>Text:</strong> click it and type.</li>
    <li><strong>Photo:</strong> click it, then choose Replace in the toolbar.</li>
    <li><strong>Link or button:</strong> click it, then click the link icon.</li>
    <li><strong>Add a gallery photo:</strong> open the Gallery page. In the Page sidebar on the right, under Gallery photos, choose a category and click Add photos.</li>
    <li><strong>Add a coach, class or camp week:</strong> open List View (the three lines at the top left), pick one that’s already there, then ⋮ → Duplicate, and edit the copy.</li>
    <li><strong>Remove one:</strong> pick it in List View, then ⋮ → Delete.</li>
    <li><strong>Undo a mistake:</strong> press Ctrl+Z, or open Revisions in the page’s settings.</li>
    <li>Click <strong>Save</strong> when you’re done.<?php echo 'draft' === $state ? ' It stays private until you publish the new website.' : ' It shows on the website right away.'; ?></li>
  </ul>
</div>
<?php endif; ?>
</div>
