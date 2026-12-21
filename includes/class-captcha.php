<?php
/**
 * Optional same-origin Sheepname Anti-spam for protected forms.
 *
 * @package SheepnameCDN
 */

namespace Sheepname\CDN;

defined( 'ABSPATH' ) || exit;

final class Captcha {
	/**
	 * Render the widget and load its script only once, on forms that opt in.
	 */
	public static function shortcode(): string {
		return self::widget();
	}

	/**
	 * Keep the old parameter for named callers. All forms use the bundled badge.
	 */
	public static function widget( string $brand_url = '' ): string {
		$markup = self::markup();
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		wp_enqueue_script( 'sheepname-captcha', 'https://' . $host . '/.sheepname/captcha.js', array(), VERSION, true );
		return $markup . '<noscript>' .
			esc_html__( 'Enable JavaScript to complete the security check.', 'sheepname' ) . '</noscript>';
	}

	/**
	 * Render the same UI for forms and on-demand previews.
	 * A preview can keep this markup in a template until the visitor starts it.
	 */
	public static function markup(): string {
		$assets = plugin_dir_url( dirname( __DIR__ ) . '/sheepname.php' ) . 'assets/';
		wp_enqueue_script( 'sheepname-antispam', $assets . 'antispam.js', array(), VERSION, true );
		return '<sheepname-captcha><sheepname-ui slot="brand" data-logo="' .
			esc_url( $assets . 'powered-by-light.svg' ) . '"></sheepname-ui></sheepname-captcha>';
	}

	/**
	 * The site-wide guard also runs before form handlers. Without signature
	 * enforcement, restrict direct origin access to prevent forged headers.
	 */
	public static function verified(): bool {
		return 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' )
			&& 'captcha' === ( $_SERVER['HTTP_X_SHEEPNAME_IP_CLASSIFICATION'] ?? '' )
			&& ( ! Request_Guard::required() || Request_Guard::verified() );
	}
}
