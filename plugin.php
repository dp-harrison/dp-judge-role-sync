<?php
/**
 * Plugin Name: DP Judge Role Sync
 * Description: When a user is assigned the Judge role in WP Admin, syncs the user meta dp-dashboard expects for judge lists and login.
 * Version: 1.0.0
 * Author: Don't Panic Projects
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DP_JUDGE_ROLE_SYNC_ROLE = 'entry_judge';

add_action( 'plugins_loaded', 'dp_judge_role_sync_bootstrap' );

function dp_judge_role_sync_bootstrap(): void {
	add_action( 'set_user_role', 'dp_judge_role_sync_on_set_role', 20, 3 );
	add_action( 'add_user_role', 'dp_judge_role_sync_on_add_role', 20, 2 );
}

/**
 * Fires when WP Admin replaces the user's role(s) with a single role.
 *
 * @param int      $user_id
 * @param string   $role
 * @param string[] $old_roles
 */
function dp_judge_role_sync_on_set_role( int $user_id, string $role, array $old_roles ): void {
	if ( $role !== DP_JUDGE_ROLE_SYNC_ROLE ) {
		return;
	}

	if ( in_array( DP_JUDGE_ROLE_SYNC_ROLE, $old_roles, true ) ) {
		return;
	}

	dp_judge_role_sync_user( $user_id );
}

/**
 * Fires when a role is added without removing existing roles.
 *
 * @param int    $user_id
 * @param string $role
 */
function dp_judge_role_sync_on_add_role( int $user_id, string $role ): void {
	if ( $role !== DP_JUDGE_ROLE_SYNC_ROLE ) {
		return;
	}

	dp_judge_role_sync_user( $user_id );
}

/**
 * Prepare a WP user for dp-dashboard judge UI after role assignment in WP Admin.
 */
function dp_judge_role_sync_user( int $user_id ): void {
	$user = get_userdata( $user_id );
	if ( ! $user instanceof WP_User ) {
		return;
	}

	dp_judge_role_sync_activation( $user_id );
	dp_judge_role_sync_default_meta( $user_id );
	dp_judge_role_sync_categories( $user );

	delete_transient( 'user_meta_' . $user_id );

	do_action( 'dp_judge_role_synced', $user_id, $user );

	$assigned = get_user_meta( $user_id, 'assigned_categories', true );
	if ( ! is_array( $assigned ) || $assigned === [] ) {
		set_transient(
			'dp_judge_sync_notice_' . get_current_user_id(),
			$user_id,
			MINUTE_IN_SECONDS
		);
	}
}

/**
 * Match Handler\Users\set_activation_status() in dp-dashboard.
 */
function dp_judge_role_sync_activation( int $user_id ): void {
	global $wpdb;

	$wpdb->update(
		$wpdb->users,
		[ 'user_activation_key' => '' ],
		[ 'ID' => $user_id ],
		[ '%s' ],
		[ '%d' ]
	);

	update_user_meta( $user_id, 'activation_status', 'ACTIVATED' );

	if ( ! get_user_meta( $user_id, 'activation_time', true ) ) {
		update_user_meta( $user_id, 'activation_time', gmdate( 'Y-m-d H:i:s' ) );
	}

	clean_user_cache( $user_id );
}

/**
 * Default judge meta used by judge-list and judge dashboard when created via dashboard forms.
 */
function dp_judge_role_sync_default_meta( int $user_id ): void {
	$defaults = [
		'assigned_categories' => [],
		'is_current'          => 'true',
		'display_order'       => '0',
	];

	foreach ( $defaults as $key => $value ) {
		$existing = get_user_meta( $user_id, $key, true );

		if ( $existing === '' || $existing === false || $existing === null ) {
			update_user_meta( $user_id, $key, $value );
		}
	}
}

/**
 * Optionally assign categories and sync dpa_award_category.judges_assigned.
 */
function dp_judge_role_sync_categories( WP_User $user ): void {
	$category_ids = apply_filters( 'dp_judge_role_sync_category_ids', [], $user->ID, $user );

	$category_ids = array_values(
		array_filter(
			array_map( 'intval', (array) $category_ids )
		)
	);

	if ( ! $category_ids ) {
		return;
	}

	if ( function_exists( 'DontPanicAwards\Dashboard\Handler\Users\assign_judge_categories' ) ) {
		\DontPanicAwards\Dashboard\Handler\Users\assign_judge_categories( $category_ids, $user );
		return;
	}

	dp_judge_role_sync_categories_fallback( $user->ID, $category_ids );
}

/**
 * Minimal category sync when dp-dashboard helper is unavailable.
 */
function dp_judge_role_sync_categories_fallback( int $user_id, array $category_ids ): void {
	if ( ! class_exists( '\DontPanicAwards\Entries\Models\Category' ) ) {
		return;
	}

	$assigned = get_user_meta( $user_id, 'assigned_categories', true );
	$assigned = is_array( $assigned ) ? $assigned : [];

	foreach ( $category_ids as $category_id ) {
		$category = \DontPanicAwards\Entries\Models\Category::find( $category_id );
		if ( ! $category ) {
			continue;
		}

		$judges = array_filter( array_map( 'intval', explode( ',', (string) $category->judges_assigned ) ) );
		if ( ! in_array( $user_id, $judges, true ) ) {
			$judges[] = $user_id;
			$category->update(
				[
					'judges_assigned' => implode( ',', $judges ),
				]
			);
		}

		if ( ! in_array( $category_id, $assigned, true ) ) {
			$assigned[] = $category_id;
		}
	}

	update_user_meta( $user_id, 'assigned_categories', $assigned );
}

add_action(
	'admin_notices',
	static function (): void {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}

		$user_id = get_transient( 'dp_judge_sync_notice_' . get_current_user_id() );
		if ( ! $user_id ) {
			return;
		}

		delete_transient( 'dp_judge_sync_notice_' . get_current_user_id() );

		$user = get_userdata( (int) $user_id );
		$name = $user ? $user->display_name : '#' . (int) $user_id;

		echo '<div class="notice notice-warning is-dismissible"><p>';
		printf(
			/* translators: %s: user display name */
			esc_html__( 'Judge role synced for %s. Assign categories in Site Dashboard → Judges → Edit judge.', 'dp-judge-role-sync' ),
			esc_html( $name )
		);
		echo '</p></div>';
	}
);
