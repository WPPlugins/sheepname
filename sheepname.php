<?php
/**
 * Plugin Name: Sheepname
 * Plugin URI: https://sheepname.com/#wordpress-cdn
 * Description: Verify signed requests, protect forms with Sheepname Anti-spam, and clear your site's CDN cache from the WordPress toolbar.
 * Version: 1.3.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Sheepname
 * Author URI: https://sheepname.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sheepname
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.3.1';
const ACTION  = 'sheepname_purge_cache';

require_once __DIR__ . '/includes/class-proof.php';
require_once __DIR__ . '/includes/class-signing-keys.php';
require_once __DIR__ . '/includes/class-request-signature.php';
require_once __DIR__ . '/includes/class-request-guard.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-client.php';
require_once __DIR__ . '/includes/class-toolbar.php';
require_once __DIR__ . '/includes/class-captcha.php';

add_action( 'plugins_loaded', array( Request_Guard::class, 'boot' ), PHP_INT_MIN );
add_filter( 'sanitize_option_' . Request_Guard::OPTION, array( Settings::class, 'sanitize' ) );
add_action( 'admin_menu', array( Settings::class, 'menu' ) );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( Settings::class, 'links' ) );
add_action( 'admin_post_' . Settings::ACTION, array( Settings::class, 'save' ) );

add_shortcode( 'sheepname_antispam', array( Captcha::class, 'shortcode' ) );
add_shortcode( 'sheepname_captcha', array( Captcha::class, 'shortcode' ) );

add_action( 'wp_ajax_nopriv_' . Proof::ACTION, array( Proof::class, 'serve' ) );
add_filter( 'user_has_cap', array( Toolbar::class, 'default_permission' ), 10, 4 );
add_action( 'admin_bar_menu', array( Toolbar::class, 'add_button' ), 90 );
add_action( 'admin_bar_init', array( Toolbar::class, 'enqueue' ) );
add_action( 'wp_ajax_' . ACTION, array( Toolbar::class, 'purge' ) );
