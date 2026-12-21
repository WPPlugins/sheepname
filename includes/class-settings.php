<?php
/**
 * Sheepname settings for site administrators.
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

final class Settings {
	public const ACTION = 'sheepname_save_security';

	public static function url(): string {
		return admin_url( 'options-general.php?page=sheepname' );
	}

	public static function links( array $links ): array {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'sheepname' ) . '</a>' );
		}
		return $links;
	}

	public static function menu(): void {
		add_options_page( 'Sheepname', 'Sheepname', 'manage_options', 'sheepname', array( self::class, 'page' ) );
	}

	private static function guidance(): string {
		switch ( Request_Guard::status() ) {
			case 'missing':
				if ( Request_Signature::supports_ml_dsa() ) {
					return __( 'Turn on Request signing in the CDN settings for this hostname, then reload this page through the CDN.', 'sheepname' );
				}
				// Recommend the compatible option before the first signed visit.
				return self::compatibility_help();
			case 'unsupported':
				return self::compatibility_help();
			case 'sodium_unavailable':
				return __( 'Ask your host to enable the PHP Sodium extension for Ed25519, then reload this page.', 'sheepname' );
			case 'unavailable':
				return __( 'Check that WordPress can reach waf.sheepname.com over HTTPS. Try again in a minute.', 'sheepname' );
			case 'expired':
				return __( 'Reload this page. If signatures still expire, ask your host to check the server clock.', 'sheepname' );
			default:
				return __( 'Reload this page through the CDN. If verification still fails, check that the web server preserves the original URL and signed headers.', 'sheepname' );
		}
	}

	private static function compatibility_help(): string {
		if ( function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return __( 'In the CDN settings for this hostname, enable Request signing and select Ed25519. Reload this page to verify the change.', 'sheepname' );
		}
		return __( 'Ask your host for PHP 8.4 or newer with OpenSSL 3.5 and ML-DSA support, or enable PHP Sodium for Ed25519.', 'sheepname' );
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$enabled = Request_Guard::required();
		$valid   = Request_Guard::verified();
		?>
		<div class="wrap">
			<h1>Sheepname</h1>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'sheepname' ); ?></p></div>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Request signing', 'sheepname' ); ?></h2>
			<div class="notice <?php echo $valid ? 'notice-success' : 'notice-warning'; ?> inline">
				<p><strong><?php echo esc_html( Request_Guard::label() ); ?></strong> &middot; <?php echo esc_html( Proof::hostname() ); ?></p>
				<?php if ( ! $valid ) : ?>
					<p><?php echo esc_html( self::guidance() ); ?></p>
				<?php endif; ?>
			</div>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<label>
					<input type="checkbox" name="require_signed" value="1" <?php checked( $enabled ); ?> <?php disabled( ! $valid ); ?>>
					<?php esc_html_e( 'Require signed requests', 'sheepname' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Reject unsigned or invalid requests with HTTP 403, including login, admin, API and form submissions. Disable this setting before turning off CDN signing.', 'sheepname' ); ?></p>
				<?php submit_button( null, 'primary', 'submit', true, $valid ? array() : array( 'disabled' => 'disabled' ) ); ?>
			</form>
		</div>
		<?php
	}

	// Keep the same activation condition for writes via other WordPress option APIs.
	public static function sanitize( $value ): string {
		if ( ! $value ) {
			return '0';
		}
		if ( ! Request_Guard::verified() ) {
			return Request_Guard::required() ? '1' : '0';
		}
		return '1';
	}

	public static function save(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'sheepname' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		if ( ! Request_Guard::verified() ) {
			Request_Guard::deny();
		}
		$enabled = '1' === ( $_POST['require_signed'] ?? '' );
		update_option( Request_Guard::OPTION, $enabled ? '1' : '0' );
		if ( Request_Guard::required() !== $enabled ) {
			wp_die( esc_html__( 'Could not save Sheepname settings.', 'sheepname' ), '', array( 'response' => 500 ) );
		}
		wp_safe_redirect( self::url() . '&updated=1' );
		exit;
	}
}
