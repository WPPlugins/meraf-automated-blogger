<?php
/**
 * Plugin Name:       MERAF Automated Blogger
 * Description:       Keeps your blog going on a schedule. Claude in your own Claude account (through MCP), or OpenAI or Gemini with your API key, finds what your readers search for and writes in your brand's voice; your website checks each article and publishes it at its time.
 * Version:           2.0.4
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Requires Plugins:  mcp-adapter
 * Author:            QRSVP Team
 * Author URI:        https://qrsvp.pro/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       meraf-automated-blogger
 *
 * @package MERAF_Automated_Blogger
 */

// This file must stay parseable by very old PHP: it is the only file loaded
// before the version check below, and a parse error here is a white screen
// on exactly the hosts the check exists to warn.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MERAF_BLOGGER_VERSION', '2.0.4' );
define( 'MERAF_BLOGGER_DB_VERSION', 3 );
// The version of the hooks other plugins build on (MERAF Automated Blogger
// Pro; docs/architecture.md §14.1). Raised when a hook an extension relies on
// changes or arrives; an extension says which version it needs. 2 (2.0.0):
// pictures made by AI, research again on a schedule and skills are Pro's,
// and MERAF_Blogger_Admin::hook() is there for an extension's assets.
define( 'MERAF_BLOGGER_API_VERSION', 2 );
define( 'MERAF_BLOGGER_FILE', __FILE__ );
define( 'MERAF_BLOGGER_DIR', plugin_dir_path( __FILE__ ) );
define( 'MERAF_BLOGGER_URL', plugin_dir_url( __FILE__ ) );
define( 'MERAF_BLOGGER_MIN_PHP', '8.2' );

if ( version_compare( PHP_VERSION, MERAF_BLOGGER_MIN_PHP, '<' ) ) {
	add_action( 'admin_notices', 'meraf_blogger_php_version_notice' );

	/**
	 * Say why nothing happened rather than fataling on newer syntax.
	 */
	function meraf_blogger_php_version_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
					__( 'MERAF Automated Blogger needs PHP %1$s or newer, and this website runs PHP %2$s. Ask your host to upgrade PHP; the plugin stays inactive until then.', 'meraf-automated-blogger' ),
					MERAF_BLOGGER_MIN_PHP,
					PHP_VERSION
				)
			)
		);
	}

	return;
}

require_once MERAF_BLOGGER_DIR . 'includes/class-meraf-blogger-autoloader.php';
MERAF_Blogger_Autoloader::register();

// Before any plugin can ask who the user is: WordPress keeps its first
// answer for the whole request. After the cookie (10) and Application
// Passwords (20); the class loads only when a request is decided.
add_filter( 'determine_current_user', array( 'MERAF_Blogger_Auth', 'determine_user' ), 30 );

// WP-Cron reads its intervals before plugins_loaded can run on a cron
// request; an event whose interval is unknown is never run again.
add_filter( 'cron_schedules', array( 'MERAF_Blogger_Installer', 'cron_schedules' ) );

register_activation_hook( __FILE__, array( 'MERAF_Blogger_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MERAF_Blogger_Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'MERAF_Blogger', 'boot' ) );
