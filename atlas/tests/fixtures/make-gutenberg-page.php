<?php

/**
 * Dev helper for the phase 2 editor-validity check: creates a draft Gutenberg page through the
 * Atlas ability and prints its id and edit link. Run with: wp eval-file <this file>
 */

// No strict_types here: wp eval-file wraps the file in eval(), where that declaration is not allowed.
wp_set_current_user(1);

$markup = implode("\n\n", [
    "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Atlas editor check</h2>\n<!-- /wp:heading -->",
    "<!-- wp:paragraph -->\n<p>Body text for the editor validity check.</p>\n<!-- /wp:paragraph -->",
    "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"#\">Go</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->",
]);

$result = wp_get_ability('atlas/blocks-write-content')->execute(['title' => 'Atlas editor check', 'markup' => $markup]);
if (is_wp_error($result)) {
    fwrite(STDERR, $result->get_error_message() . "\n");
    exit(1);
}
echo 'POST_ID=' . $result['post_id'] . "\n";
