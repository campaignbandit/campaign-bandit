<?php
/**
 * The admin stylesheet and its small script, registered once (05 §10).
 *
 * Nine screens across both plugins used to enqueue `assets/admin.css` by writing out
 * its URL and version themselves. That worked, but it left no single place to say
 * anything about the stylesheet — and right-to-left needs exactly that: WordPress swaps
 * a stylesheet for its `-rtl` counterpart only when the handle has been told it has
 * one, and telling it nine times is nine chances to tell it eight.
 *
 * Registering here means the screens ask for the handle and nothing else, and an Arabic
 * or Hebrew admin gets `admin-rtl.css` without any of them knowing.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

/**
 * Registration for the shared admin stylesheet.
 */
final class AdminStyle {

	public const HANDLE = 'campaign-bandit-admin';

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		// Early, so every screen's own enqueue finds the handle already registered.
		add_action( 'admin_enqueue_scripts', array( self::class, 'register_style' ), 1 );
	}

	/**
	 * Register the stylesheet and say that it has a right-to-left version.
	 */
	public static function register_style(): void {
		wp_register_style(
			self::HANDLE,
			plugins_url( 'assets/admin.css', CAMPAIGNBANDIT_FILE ),
			array(),
			AssetVersion::of( CAMPAIGNBANDIT_FILE, plugin_dir_path( CAMPAIGNBANDIT_FILE ) . 'assets/admin.css', CAMPAIGNBANDIT_VERSION )
		);
		// 'replace': serve admin-rtl.css instead of admin.css, rather than after it.
		// The file is generated from admin.css by `npm run build:rtl`.
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		// The script that asks before a form does something that cannot be undone. It
		// goes wherever the stylesheet goes, which is this plugin's own screens.
		wp_register_script(
			self::HANDLE,
			plugins_url( 'assets/admin.js', CAMPAIGNBANDIT_FILE ),
			array(),
			AssetVersion::of( CAMPAIGNBANDIT_FILE, plugin_dir_path( CAMPAIGNBANDIT_FILE ) . 'assets/admin.js', CAMPAIGNBANDIT_VERSION ),
			array( 'in_footer' => true )
		);
	}

	/**
	 * Put the stylesheet on this screen.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}
}
