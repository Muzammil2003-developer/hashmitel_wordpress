<?php
/**
 * Plugin Name: ISP360 Speed
 * Description: Defer JS, trim Google Font weights, drop emoji/oEmbed/migrate, lazy-load images.
 */
add_filter('script_loader_tag', function ($tag, $handle) {
    if (is_admin()) return $tag;
    if (strpos($tag, ' defer') === false && strpos($tag, 'src=') !== false) {
        $tag = str_replace('<script ', '<script defer ', $tag);
    }
    return $tag;
}, 10, 2);

add_filter('style_loader_src', function ($src) {
    if (strpos($src, 'fonts.googleapis.com') !== false) {
        // Only the weights the design uses + swap so text shows immediately.
        $src = preg_replace('/family=([^&]+)/', 'family=Nunito+Sans:wght@400;600;700;800', $src);
        $src = str_replace(['display=auto', 'display=block'], 'display=swap', $src);
        if (strpos($src, 'display=') === false) $src .= '&display=swap';
    }
    return $src;
});

add_action('wp_enqueue_scripts', function () {
    wp_deregister_script('wp-embed');
}, 100);

add_action('init', function () {
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('wp_head', 'wp_oembed_add_discovery_links');
    remove_action('wp_head', 'wp_oembed_add_host_js');
    remove_action('wp_head', 'rsd_link');
    remove_action('wp_head', 'wlwmanifest_link');
    remove_action('wp_head', 'wp_generator');
    remove_action('wp_head', 'rest_output_link_wp_head');
    add_filter('emoji_svg_url', '__return_false');
});

add_filter('wp_get_attachment_image_attributes', function ($attr) {
    if (empty($attr['loading'])) $attr['loading'] = 'lazy';
    $attr['decoding'] = 'async';
    return $attr;
});
add_filter('wp_lazy_loading_enabled', '__return_true');
