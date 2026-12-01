<?php
/**
 * Uninstall: removes the plugin's own data only when its settings ask for
 * it ("Remove data"). Articles it wrote are the website's posts and always
 * stay; only the plugin's notes on them (its post meta) go, and the title
 * cards stay with their articles.
 *
 * On a multisite network each site decides for itself, by its own "Remove
 * data": until 2.0.4 only the site the plugin was deleted from was cleaned,
 * and every other site kept its tables and settings (review, 27 Nov 2026).
 *
 * @package MERAF_Automated_Blogger
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the plugin's data from the current site, if its settings ask for it.
 *
 * @return bool Whether this site's data was removed.
 */
function meraf_blogger_uninstall_site(): bool {
	global $wpdb;

	$settings = get_option( 'meraf_blogger_settings', [] );
	if ( ! is_array( $settings ) || empty( $settings['remove_data'] ) ) {
		return false;
	}

	foreach ( [ 'meraf_blogger_clients', 'meraf_blogger_grants', 'meraf_blogger_tokens', 'meraf_blogger_log', 'meraf_blogger_slots', 'meraf_blogger_keywords' ] as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing the plugin's own tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
	}

	foreach (
		[
			'meraf_blogger_settings',
			'meraf_blogger_plans',
			'meraf_blogger_profile',
			'meraf_blogger_skills',
			'meraf_blogger_questions',
			'meraf_blogger_warned',
			'meraf_blogger_watch_ran',
			'meraf_blogger_digest_week',
			'meraf_blogger_indexnow_key',
			'meraf_blogger_db_version',
			'meraf_blogger_db_error',
			'meraf_blogger_pictures_month',
			'meraf_blogger_requests',
			'meraf_blogger_keyword_proposal',
			'meraf_blogger_ai_month',
			'meraf_blogger_writer_job',
			'meraf_blogger_writer_last',
			'meraf_blogger_writer_pause',
			'meraf_blogger_writer_told',
			'meraf_blogger_proposal_jobs',
			'meraf_blogger_search_console',
			'meraf_blogger_refresh',
			'meraf_blogger_keywords_removed',
		] as $option
	) {
		delete_option( $option );
	}

	// Search Console's numbers were transients until 1.5.1: an older install may hold them.
	foreach ( [ 'meraf_blogger_reach', 'meraf_blogger_sc_28_query', 'meraf_blogger_sc_28_page', 'meraf_blogger_sc_90_query', 'meraf_blogger_sc_90_page' ] as $transient ) {
		delete_transient( $transient );
	}
	// The rest are short-lived (rate limits, connection requests waiting):
	// gone with the cache when there is one, from wp_options here otherwise.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing the plugin's own transients on uninstall.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_meraf_blogger_' ) . '%', $wpdb->esc_like( '_transient_timeout_meraf_blogger_' ) . '%' ) );

	// The plugin's notes on its articles; the articles themselves stay.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing the plugin's own post meta on uninstall.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $wpdb->esc_like( '_meraf_blogger_' ) . '%' ) );

	foreach ( [ 'meraf_blogger_cleanup', 'meraf_blogger_watch', 'meraf_blogger_indexnow', 'meraf_blogger_make_picture', 'meraf_blogger_write', 'meraf_blogger_propose' ] as $event ) {
		wp_unschedule_hook( $event );
	}

	return true;
}

$meraf_blogger_removed = false;
if ( is_multisite() ) {
	$meraf_blogger_sites = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);
	foreach ( $meraf_blogger_sites as $meraf_blogger_site ) {
		switch_to_blog( (int) $meraf_blogger_site );
		$meraf_blogger_removed = meraf_blogger_uninstall_site() || $meraf_blogger_removed;
		restore_current_blog();
	}
} else {
	$meraf_blogger_removed = meraf_blogger_uninstall_site();
}

// What each person chose on the plugin's screens (the Pro bar closed, the
// Activity tab's entries a page): the users table is the whole network's,
// so it goes once a site's data went.
if ( $meraf_blogger_removed ) {
	foreach ( [ 'meraf_blogger_pro_bar_closed', 'meraf_blogger_activity_per_page' ] as $meraf_blogger_meta ) {
		delete_metadata( 'user', 0, $meraf_blogger_meta, '', true );
	}
}
