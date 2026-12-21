<?php
/**
 * Site-wide verification before WordPress dispatches front-end and admin requests.
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

final class Request_Guard {
	public const OPTION = 'sheepname_require_signed_requests';

	private static $server;
	private static $status;

	/**
	 * Capture the URI and headers before wp_magic_quotes() and URL rewrites.
	 * With enforcement off, only the toolbar and settings need verification.
	 */
	public static function boot(): void {
		self::$server = $_SERVER;
		self::$status = null;
		if ( 'cli' === PHP_SAPI && ! isset( $_SERVER['REQUEST_METHOD'] ) ) {
			return;
		}
		if ( self::required() && ! self::verified() ) {
			self::deny();
		}
	}

	public static function required(): bool {
		return (bool) get_option( self::OPTION, false );
	}

	public static function verified(): bool {
		return 'valid' === self::status();
	}

	// Consume the nonce exactly once, including on the settings POST.
	public static function status(): string {
		if ( null === self::$status ) {
			self::$status = Request_Signature::verify( self::$server ?? array(), time() );
		}
		return self::$status;
	}

	public static function deny(): void {
		nocache_headers();
		status_header( 403 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		exit( 'A valid Sheepname request signature is required.' );
	}

	public static function label(): string {
		switch ( self::status() ) {
			case 'valid':
				return __( 'Sheepname request signature verified', 'sheepname' );
			case 'missing':
				return __( 'No Sheepname request signature', 'sheepname' );
			case 'expired':
				return __( 'Sheepname request signature expired', 'sheepname' );
			case 'unavailable':
				return __( 'Sheepname verification key unavailable', 'sheepname' );
			case 'unsupported':
				return __( 'This server cannot verify ML-DSA-44 signatures', 'sheepname' );
			case 'sodium_unavailable':
				return __( 'This server cannot verify Ed25519 signatures', 'sheepname' );
			case 'rejected':
				return __( 'Request signature already used or replay check failed', 'sheepname' );
			default:
				return __( 'Invalid Sheepname request signature', 'sheepname' );
		}
	}
}
