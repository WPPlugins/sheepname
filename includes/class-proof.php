<?php
/**
 * Temporary proof of control over a single website.
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

/**
 * Only a digest is published. The signed challenge stays in the initiating PHP request.
 */
final class Proof {
	public const TYPE   = 'wordpress-ajax';
	public const ACTION = 'sheepname_cdn_proof';

	private const PATH  = '/wp-admin/admin-ajax.php';
	private const TOKEN = '/\A[A-Za-z0-9_-]{43}\z/';

	/**
	 * Use the configured public site address, including any www label.
	 */
	public static function hostname(): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME )
			|| false === strpos( $host, '.' ) || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		return $host;
	}

	/**
	 * Use a hex key because transient names can be compared case-insensitively.
	 */
	private static function key( string $host, string $token ): string {
		return 'sheepname_cdn_' . hash( 'sha256', $host . "\0" . $token );
	}

	/**
	 * Publish a proof only for the lifetime of the verification request.
	 *
	 * @param string   $host   Configured site hostname.
	 * @param array    $data   Challenge response from the Sheepname API.
	 * @param callable $verify Submits the signed challenge.
	 * @return true|\WP_Error
	 */
	public static function publish( string $host, array $data, callable $verify ) {
		$token     = $data['token'] ?? null;
		$challenge = $data['challenge'] ?? null;
		$lifetime  = $data['expires_in'] ?? null;
		$check     = $data['check'] ?? null;
		if ( self::TYPE !== ( $data['type'] ?? null )
			|| ! is_array( $check ) || 3 !== count( $check )
			|| 'POST' !== ( $check['method'] ?? null )
			|| self::PATH !== ( $check['path'] ?? null )
			|| self::ACTION !== ( $check['action'] ?? null )
			|| ! is_string( $token ) || ! preg_match( self::TOKEN, $token )
			|| ! is_string( $challenge ) || '' === $challenge
			|| ! is_int( $lifetime ) || $lifetime < 1 || $lifetime > 120 ) {
			return new \WP_Error( 'invalid_response', __( 'Sheepname returned an invalid challenge.', 'sheepname' ), 502 );
		}

		$key    = self::key( $host, $token );
		$digest = rtrim( strtr( base64_encode( hash( 'sha256', $challenge, true ) ), '+/', '-_' ), '=' );
		if ( ! set_transient( $key, $digest, $lifetime ) ) {
			return new \WP_Error( 'proof_unavailable', __( 'WordPress could not save the temporary verification proof.', 'sheepname' ), 500 );
		}

		try {
			return $verify( $challenge );
		} finally {
			delete_transient( $key );
		}
	}

	/**
	 * Only read an existing proof for the fixed, anonymous AJAX request.
	 *
	 * @param array $server HTTP server variables.
	 * @param array $form   Submitted form fields.
	 */
	public static function lookup( array $server, array $form ): string {
		$token      = $form['token'] ?? null;
		$media_type = explode( ';', $server['CONTENT_TYPE'] ?? '', 2 )[0];
		if ( 'POST' !== ( $server['REQUEST_METHOD'] ?? null )
			|| self::PATH !== ( $server['REQUEST_URI'] ?? null )
			|| 'application/x-www-form-urlencoded' !== strtolower( trim( $media_type ) )
			|| 2 !== count( $form ) || self::ACTION !== ( $form['action'] ?? null )
			|| ! is_string( $token ) || ! preg_match( self::TOKEN, $token ) ) {
			return '';
		}
		$site = self::hostname();
		if ( '' === $site || strtolower( $server['HTTP_HOST'] ?? '' ) !== $site ) {
			return '';
		}

		$digest = get_transient( self::key( $site, $token ) );
		return is_string( $digest ) && preg_match( self::TOKEN, $digest ) ? $token . '.' . $digest : '';
	}

	/**
	 * Respond to Sheepname without creating a proof or initiating a purge.
	 */
	public static function serve(): void {
		// This public, read-only callback validates the exact request and token in lookup().
		$body = self::lookup( $_SERVER, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		status_header( '' === $body ? 403 : 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		header( 'X-Content-Type-Options: nosniff' );
		echo esc_html( $body );
		exit;
	}
}
