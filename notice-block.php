<?php

/**
 * Plugin Name:     Notice
 * Plugin URI: 		https://essential-blocks.com/
 * Description:     Put Spotlight On News, Announcements & Let The Visitors Find It Easily
 * Version:         1.4.4
 * Author:          WPDeveloper
 * Author URI: 		https://wpdeveloper.com/
 * License:         GPL-2.0-or-later
 * License URI:     https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:     notice-block
 * Requires at least: 6.0
 * Requires PHP:    7.4
 *
 * @package         notice-block
 */

/**
 * Registers all block assets so that they can be enqueued through the block editor
 * in the corresponding context.
 *
 * @see https://developer.wordpress.org/block-editor/tutorials/block-tutorial/applying-styles-with-stylesheets/
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
	exit;
}

if (!defined('NOTICE_BLOCK_VERSION')) {
	define('NOTICE_BLOCK_VERSION', "1.4.4");
}
if (!defined('NOTICE_BLOCK_ADMIN_URL')) {
	define('NOTICE_BLOCK_ADMIN_URL', plugin_dir_url(__FILE__));
}
if (!defined('NOTICE_BLOCK_ADMIN_PATH')) {
	define('NOTICE_BLOCK_ADMIN_PATH', dirname(__FILE__));
}

require_once __DIR__ . '/includes/font-loader.php';
require_once __DIR__ . '/includes/helpers.php';

/**
 * The style handler ships as a git submodule and is what generates and
 * enqueues this block's frontend CSS. Guard the require so an uninitialised
 * submodule degrades instead of fataling the whole site — but surface it as an
 * admin notice, because without it the block renders completely unstyled on the
 * frontend and the failure is otherwise silent.
 */
if (file_exists(__DIR__ . '/lib/style-handler/style-handler.php')) {
	require_once __DIR__ . '/lib/style-handler/style-handler.php';
} else {
	add_action('admin_notices', function () {
		if (!current_user_can('activate_plugins')) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__('Notice Block:', 'notice-block'),
			esc_html__('the bundled style-handler library is missing, so the block will render without any styling on the frontend. This is a git submodule, not a compiled asset. If you are running from a git checkout, run "git submodule update --init --recursive" in the plugin directory. If this is an installed release, reinstall the complete package.', 'notice-block')
		);
	});
}

function create_block_notice_block_init()
{

	$script_asset_path = NOTICE_BLOCK_ADMIN_PATH . "/dist/index.asset.php";
	if (!file_exists($script_asset_path)) {
		// Missing build output must not fatal the whole site on `init`.
		add_action('admin_notices', function () {
			if (!current_user_can('activate_plugins')) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__('Notice Block: build output is missing. Run `npm install && npm run build` in the plugin directory.', 'notice-block')
			);
		});
		return;
	}
	$script_asset = require($script_asset_path);
	if (!is_array($script_asset)) {
		$script_asset = array();
	}
	$script_asset_deps    = isset($script_asset['dependencies']) && is_array($script_asset['dependencies']) ? $script_asset['dependencies'] : array();
	$script_asset_version = isset($script_asset['version']) ? $script_asset['version'] : NOTICE_BLOCK_VERSION;

	$all_dependencies = array_merge($script_asset_deps, array(
		'wp-blocks',
		'wp-i18n',
		'wp-element',
		'wp-block-editor',
		'notice-block-controls-util',
		'essential-blocks-eb-animation'
	));

	$index_js     = NOTICE_BLOCK_ADMIN_URL . 'dist/index.js';
	wp_register_script(
		'create-block-notice-block-editor',
		$index_js,
		$all_dependencies,
		$script_asset_version,
		true
	);

	$load_animation_js = NOTICE_BLOCK_ADMIN_URL . 'assets/js/eb-animation-load.js';
	wp_register_script(
		'essential-blocks-eb-animation',
		$load_animation_js,
		array(),
		NOTICE_BLOCK_VERSION,
		true
	);

	$animate_css = NOTICE_BLOCK_ADMIN_URL . 'assets/css/animate.min.css';
	wp_register_style(
		'essential-blocks-animation',
		$animate_css,
		array(),
		NOTICE_BLOCK_VERSION
	);


	$frontend_js = NOTICE_BLOCK_ADMIN_URL . 'dist/frontend/index.js';
	wp_register_script(
		'essential-blocks-notice-frontend',
		$frontend_js,
		array('essential-blocks-eb-animation'),
		NOTICE_BLOCK_VERSION,
		true
	);

	/**
	 * `dist/style.css` is only emitted when something under `src/` imports a
	 * stylesheet. Nothing does today — every visual style for this block is
	 * generated at runtime by the style handler — so registering the URL
	 * unconditionally produced a 404 in both the editor and the frontend.
	 * Fall back to a src-less handle, which still carries the animation
	 * stylesheet dependency through to whoever enqueues it.
	 */
	$style_css_path = NOTICE_BLOCK_ADMIN_PATH . '/dist/style.css';
	$style_css      = file_exists($style_css_path) ? NOTICE_BLOCK_ADMIN_URL . 'dist/style.css' : false;
	wp_register_style(
		'notice-block-editor-css',
		$style_css,
		array('essential-blocks-animation'),
		NOTICE_BLOCK_VERSION,
		"all"
	);

	// Skip registering only when the full Essential Blocks plugin already
	// provides *this* block. The name checked here used to be
	// `essential-blocks/number-counter`, copy-pasted from a sibling plugin,
	// which suppressed the Notice block whenever an unrelated block was present.
	$eb_has_block = WP_Block_Type_Registry::get_instance()->is_registered( 'essential-blocks/notice' );
	$block_args   = array(
		'editor_script' => 'create-block-notice-block-editor',
		'editor_style' 	=> 'notice-block-editor-css',
		'render_callback' => function ($attributes, $content) {
			if (!is_admin()) {
				wp_enqueue_style('notice-block-editor-css');
				wp_enqueue_script('essential-blocks-notice-frontend');

				// Icons are Dashicons (Font Awesome is disabled for this plugin).
				// Core only loads them on the frontend for logged-in users.
				if (isset($attributes['mediaType']) && 'icon' === $attributes['mediaType']) {
					wp_enqueue_style('dashicons');
				}
			}
			return $content;
		}
	);

	// Essential Blocks has its own version of this block under another name. Posts saved
	// with this one still need its render callback and front-end assets, so keep it
	// registered, but leave out the editor bundle, which can't run beside Essential Blocks.
	if ( $eb_has_block ) {
		unset( $block_args['editor_script'], $block_args['editor_style'] );
	}

	register_block_type(
		Notice_Block_Helper::get_block_register_path("notice-block/notice", NOTICE_BLOCK_ADMIN_PATH),
		$block_args
	);
}

add_action('init', 'create_block_notice_block_init');

/**
 * Block icons are filled #6C3BFF, which almost disappears on the highlighted row of
 * the "/" inserter, a selected List View row and the drag chip. Recolour them there,
 * as Essential Blocks does. The handle is shared, so the stylesheet prints once when
 * several of these plugins are active.
 */
function notice_block_icon_selected_style() {
	wp_enqueue_style(
		'eb-block-icon-selected',
		plugins_url( 'assets/css/block-icon-selected.css', __FILE__ ),
		[],
		NOTICE_BLOCK_VERSION
	);
}
add_action( 'enqueue_block_editor_assets', 'notice_block_icon_selected_style' );

/**
 * Let Essential Blocks' animation assets win on the front end when it is active.
 *
 * Both plugins register these handles and the first registration wins. This
 * plugin's loader doesn't set `window.ebAnimationLoaded`, so Essential Blocks'
 * failsafe would reveal every animated block without playing it. Essential Blocks
 * registers its own at priority 20 and handles the same `.eb___animated` classes.
 */
function notice_block_use_essential_blocks_animation() {
    if ( defined( 'ESSENTIAL_BLOCKS_VERSION' ) ) {
        wp_deregister_script( 'essential-blocks-eb-animation' );
        wp_deregister_style( 'essential-blocks-animation' );
    }
}
add_action( 'wp_enqueue_scripts', 'notice_block_use_essential_blocks_animation', 19 );

/**
 * Dashicons aren't loaded in the editor canvas by default, and any Notice can pick an icon there.
 */
function notice_block_editor_dashicons() {
	if ( is_admin() ) {
		wp_enqueue_style( 'dashicons' );
	}
}
add_action( 'enqueue_block_assets', 'notice_block_editor_dashicons' );
