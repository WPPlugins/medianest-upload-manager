<?php
/**
 * Gutenberg block registration.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blocks {
	/**
	 * Singleton.
	 *
	 * @var Blocks|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Blocks
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Register Gutenberg blocks.
	 *
	 * @return void
	 */
	public function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'mediupma-block-editor',
			MEDIUPMA_PLUGIN_URL . 'blocks/file-browser/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			MEDIUPMA_VERSION,
			true
		);

		register_block_type(
			MEDIUPMA_PLUGIN_DIR . 'blocks/file-browser',
			array(
				'render_callback' => array( $this, 'render_file_browser' ),
			)
		);
	}

	/**
	 * Render file browser block on frontend.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public function render_file_browser( $attributes ) {
		if ( ! Capabilities::can( 'view' ) ) {
			return '';
		}

		$folder = isset( $attributes['folder'] ) ? sanitize_text_field( (string) $attributes['folder'] ) : '';
		$title  = isset( $attributes['title'] ) ? sanitize_text_field( (string) $attributes['title'] ) : __( 'MediaNest Files', 'medianest-upload-manager' );

		$base = Paths::base_dir();
		if ( is_wp_error( $base ) ) {
			return '';
		}

		$scan_dir = $base;
		if ( '' !== $folder ) {
			$scan_dir = Paths::abs_path_from_relative( $folder );
			if ( is_wp_error( $scan_dir ) || ! is_dir( $scan_dir ) ) {
				return '';
			}
		}

		$tree = Tree::build_tree( $scan_dir, $base );

		ob_start();
		?>
		<div class="mediupma-block-browser">
			<h3><?php echo esc_html( $title ); ?></h3>
			<ul class="mediupma-block-list">
				<?php echo wp_kses_post( self::render_block_nodes( $tree ) ); ?>
			</ul>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render tree nodes for block output.
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 * @return string
	 */
	private static function render_block_nodes( $nodes ) {
		$html = '';
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if ( 'folder' === ( $node['type'] ?? '' ) ) {
				$html .= '<li><strong>' . esc_html( (string) $node['name'] ) . '</strong>';
				if ( ! empty( $node['children'] ) ) {
					$html .= '<ul>' . self::render_block_nodes( $node['children'] ) . '</ul>';
				}
				$html .= '</li>';
			} elseif ( 'file' === ( $node['type'] ?? '' ) ) {
				$url = isset( $node['url'] ) ? esc_url( (string) $node['url'] ) : '#';
				$html .= '<li><a href="' . $url . '" target="_blank" rel="noopener">' . esc_html( (string) $node['name'] ) . '</a></li>';
			}
		}
		return $html;
	}
}
