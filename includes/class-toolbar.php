<?php
/**
 * WordPress toolbar and authenticated action.
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

/**
 * The capability and nonce are checked again on every POST.
 */
final class Toolbar {
	private const ID = 'sheepname-purge-cache';

	/**
	 * Provide defaults without permanently changing site roles. Honor explicit grants and denials.
	 *
	 * @param array    $allcaps All permissions available to this user.
	 * @param array    $caps    Primitive capabilities being checked.
	 * @param array    $args    Original capability check arguments.
	 * @param \WP_User $user    Current user.
	 */
	public static function default_permission( array $allcaps, array $caps, array $args, \WP_User $user ): array {
		if ( in_array( ACTION, $caps, true ) && ! array_key_exists( ACTION, $allcaps ) ) {
			$allcaps[ ACTION ] = (bool) array_intersect( array( 'administrator', 'editor' ), $user->roles );
		}
		return $allcaps;
	}

	/**
	 * Skip network screens, where the target site is ambiguous.
	 */
	private static function visible(): bool {
		return is_admin_bar_showing() && ! is_network_admin() && current_user_can( ACTION );
	}

	/**
	 * Load the toolbar behavior only for authorized users.
	 */
	public static function enqueue(): void {
		if ( ! self::visible() ) {
			return;
		}

		$url = plugin_dir_url( __DIR__ ) . 'assets/';
		wp_enqueue_style( self::ID, $url . 'toolbar.css', array( 'admin-bar' ), VERSION );
		// Classic themes may render the toolbar after footer scripts.
		wp_enqueue_script(
			self::ID,
			$url . 'toolbar.js',
			array( 'wp-i18n' ),
			VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_set_script_translations( self::ID, 'sheepname' );
	}

	private static function signature_icon(): string {
		$status = Request_Guard::status();
		$state  = 'valid' === $status || 'missing' === $status ? $status : 'error';
		$label  = esc_attr( Request_Guard::label() );
		// WordPress resets width and height on every toolbar element, including SVG rectangles.
		$body   = 'M6.5 11H17.5Q20 11 20 13.5V19.5Q20 22 17.5 22H6.5Q4 22 4 19.5V13.5Q4 11 6.5 11Z';
		$loop   = 'valid' === $state ? 'M7 11V7a5 5 0 0 1 10 0v4' : 'M7 11V7a5 5 0 0 1 9.9-1';
		$mark   = 'error' === $state ? 'M10 14.5l4 4m0-4-4 4' : 'M12 15.5v2';
		$icon   = sprintf(
			'<span class="sheepname-lock sheepname-lock-%1$s" role="img" aria-label="%2$s" title="%2$s"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="%3$s %4$s %5$s"/></svg></span>',
			$state,
			$label,
			$body,
			$loop,
			$mark
		);
		if ( ! current_user_can( 'manage_options' ) ) {
			return $icon;
		}
		return '<a class="sheepname-lock-link" href="' . esc_url( Settings::url() ) . '" aria-label="' .
			$label . '. ' . esc_attr__( 'Open Sheepname settings', 'sheepname' ) . '">' . $icon . '</a>';
	}

	/**
	 * Render an action alongside the other WordPress shortcuts.
	 *
	 * @param \WP_Admin_Bar $bar WordPress toolbar.
	 */
	public static function add_button( \WP_Admin_Bar $bar ): void {
		if ( ! self::visible() ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => self::ID,
				'title' => sprintf(
					'<button type="button" data-url="%1$s" data-nonce="%2$s" aria-label="%3$s" title="%3$s"><img class="sheepname-icon" src="%4$s" width="20" height="20" alt=""><span class="ab-label">%5$s</span></button>',
					esc_url( admin_url( 'admin-ajax.php' ) ),
					esc_attr( wp_create_nonce( ACTION ) ),
					esc_attr__( 'Purge Sheepname CDN cache', 'sheepname' ),
					esc_url( plugin_dir_url( __DIR__ ) . 'assets/sheep.svg' ),
					esc_html__( 'Purge cache', 'sheepname' )
				) . self::signature_icon(),
			)
		);
	}

	/**
	 * Only the WordPress site address selects the target, never browser input.
	 */
	public static function purge(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_send_json_error( __( 'A POST request is required.', 'sheepname' ), 405 );
		}
		if ( ! current_user_can( ACTION ) || ! check_ajax_referer( ACTION, 'nonce', false ) ) {
			wp_send_json_error( __( 'Permission denied. Refresh the page and check your access.', 'sheepname' ), 403 );
		}

		$result = Client::purge();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message(), $result->get_error_data() );
		}
		wp_send_json_success();
	}
}
