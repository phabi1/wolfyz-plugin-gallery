<?php

/*
Plugin Name: Wolf Gallery
Plugin URI: http://wordpress.org/plugins/wolf-gallery/
Description: Manage custom photo and video albums with a React-powered admin page.
Author: Phabi1
Version: 0.1.0
Author URI: http://www.rollerlesloups.fr/
Requires plugins: wolf
Text Domain: wolf-gallery
Domain Path: /languages
*/

if (!defined('ABSPATH')) {
    exit;
}

require __DIR__ . '/vendor/autoload.php';

define('WOLF_GALLERY_PLUGIN_FILE', __FILE__);
define('WOLF_GALLERY_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WOLF_GALLERY_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WOLF_GALLERY_PLUGIN_VERSION', '0.1.0');

register_activation_hook(WOLF_GALLERY_PLUGIN_FILE, ['Wolf\\Gallery\\Installer', 'activate']);

$plugin = new \Wolf\Gallery\Plugin();
$plugin->run();
