<?php
/**
 * Admin UI and assets.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {
	/**
	 * Singleton.
	 *
	 * @var Admin|null
	 */
	private static $instance = null;

	/**
	 * Slug.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'mediupma-files';

	/**
	 * Nonce action.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'mediupma_admin_nonce';

	/**
	 * Capability.
	 *
	 * @var string
	 */
	const CAPABILITY = 'upload_files';

	/**
	 * Get instance.
	 *
	 * @return Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_media_page(
			__( 'MediaNest Upload Manager', 'medianest-upload-manager' ),
			__( 'MediaNest Upload Manager', 'medianest-upload-manager' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue assets on our page.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'media_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'mediupma-admin',
			MEDIUPMA_PLUGIN_URL . 'assets/admin.css',
			array(),
			MEDIUPMA_VERSION
		);

		// Plupload is bundled with WP and supports chunking.
		wp_enqueue_script( 'plupload-all' );

		wp_enqueue_script(
			'mediupma-admin',
			MEDIUPMA_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery', 'plupload-all' ),
			MEDIUPMA_VERSION,
			true
		);

		$max_upload    = wp_max_upload_size();
		$max_upload_mb = $max_upload ? round( $max_upload / 1024 / 1024, 2 ) : 0;

		wp_localize_script(
			'mediupma-admin',
			'MEDIUPMA',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
				'capability'  => self::CAPABILITY,
				'maxUpload'   => $max_upload,
				'maxUploadMB' => $max_upload_mb,
				'baseDirName' => Paths::BASE_DIRNAME,
				'allowedExt'  => implode( ',', File_Validator::allowed_extensions() ),
				'i18n'        => array(
					'fileTypeNotAllowed' => __( 'File type not allowed. Only images (JPG, PNG, GIF, WebP) and PDF are permitted.', 'medianest-upload-manager' ),
					'uploading'        => __( 'Uploading...', 'medianest-upload-manager' ),
					'refreshing'       => __( 'Refreshing...', 'medianest-upload-manager' ),
					'importing'        => __( 'Importing...', 'medianest-upload-manager' ),
					'imported'         => __( 'Imported', 'medianest-upload-manager' ),
					'uploadError'      => __( 'Upload failed.', 'medianest-upload-manager' ),
					'importError'      => __( 'Import failed.', 'medianest-upload-manager' ),
					'requestFailed'    => __( 'Request failed.', 'medianest-upload-manager' ),
					'refreshFailed'    => __( 'Failed to refresh the file list.', 'medianest-upload-manager' ),
					'noFilesSelected'  => __( 'No files selected.', 'medianest-upload-manager' ),
					'import'           => __( 'Import', 'medianest-upload-manager' ),
					'edit'             => __( 'Edit', 'medianest-upload-manager' ),
					'uploadCompleteOk' => __( 'OK', 'medianest-upload-manager' ),
				),
			)
		);
	}

	/**
	 * Render page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'medianest-upload-manager' ) );
		}
		?>
		<div class="wrap mediupma-wrap">
			<h1><?php echo esc_html__( 'MediaNest Upload Manager', 'medianest-upload-manager' ); ?></h1>

			<div class="notice notice-info">
				<p>
					<?php echo esc_html__( 'Uploaded files will be stored inside your WordPress uploads directory (in a dedicated subfolder).', 'medianest-upload-manager' ); ?>
				</p>
				<p>
					<?php
					printf(
						/* translators: 1: size */
						esc_html__( 'Server max upload size (wp_max_upload_size): %s MB. "Any size" depends on PHP/Nginx/Apache limits.', 'medianest-upload-manager' ),
						esc_html( (string) round( wp_max_upload_size() / 1024 / 1024, 2 ) )
					);
					?>
				</p>
			</div>

			<div class="mediupma-grid">
				<div class="mediupma-card">
					<h2><?php echo esc_html__( 'Upload', 'medianest-upload-manager' ); ?></h2>

					<div class="mediupma-row">
						<label for="mediupma-target-path">
							<?php echo esc_html__( 'Target folder (optional)', 'medianest-upload-manager' ); ?>
						</label>
						<input type="text" id="mediupma-target-path" class="regular-text" placeholder="<?php echo esc_attr__( 'e.g. invoices/2026', 'medianest-upload-manager' ); ?>" />
						<p class="description">
							<?php echo esc_html__( 'Leave empty to upload to the base folder. Nested folders will be created automatically. Allowed file types: JPG, PNG, GIF, WebP, and PDF.', 'medianest-upload-manager' ); ?>
						</p>
					</div>

					<div id="mediupma-uploader">
						<button id="mediupma-browse" class="button button-primary"><?php echo esc_html__( 'Select files', 'medianest-upload-manager' ); ?></button>
						<button id="mediupma-start" class="button"><?php echo esc_html__( 'Start upload', 'medianest-upload-manager' ); ?></button>
					</div>

					<div class="mediupma-progress">
						<div class="mediupma-progress-bar" id="mediupma-progress-bar" style="width:0%"></div>
					</div>
					<div id="mediupma-status" class="mediupma-status" aria-live="polite"></div>
					<ul id="mediupma-filelist" class="mediupma-filelist"></ul>
				</div>

				<div class="mediupma-card">
					<h2><?php echo esc_html__( 'Directory browser', 'medianest-upload-manager' ); ?></h2>
					<p class="description">
						<?php echo esc_html__( 'Browse files from the dedicated uploads subfolder and import images or PDF files into the Media Library.', 'medianest-upload-manager' ); ?>
					</p>
					<div class="mediupma-actions">
						<button id="mediupma-refresh" class="button"><?php echo esc_html__( 'Refresh', 'medianest-upload-manager' ); ?></button>
					</div>
					<div id="mediupma-tree" class="mediupma-tree" role="tree" aria-label="<?php echo esc_attr__( 'MediaNest Upload Manager tree', 'medianest-upload-manager' ); ?>"></div>
				</div>
			</div>
		</div>
		<?php
	}
}
