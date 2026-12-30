<?php
/* ── COACHING TEAM ── */
// A coach without a photo shows "Photo coming soon" on the site. In the editor the same spot is
// the normal Upload / Media Library box, so adding a photo there replaces the placeholder.
function asf_coach_photo_placeholder( $content, $block ) {
    $class = isset( $block['attrs']['className'] ) ? $block['attrs']['className'] : '';
    if ( 'core/image' !== $block['blockName'] || false === strpos( $class, 'coach-photo' ) || preg_match( '/<img[^>]+src="[^"]+/', $content ) ) {
        return $content;
    }
    return '<div class="coach-photo coach-photo-placeholder">Photo coming soon</div>';
}
add_filter( 'render_block', 'asf_coach_photo_placeholder', 10, 2 );
