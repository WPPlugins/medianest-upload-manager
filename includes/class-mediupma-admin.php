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
	 * Legacy capability constant.
	 *
	 * @var string
	 */
	const CAPABILITY = 'mediupma_access';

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
		$settings      = Settings::get_all();

		wp_localize_script(
			'mediupma-admin',
			'MEDIUPMA',
			array(
				'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
				'nonce'             => wp_create_nonce( self::NONCE_ACTION ),
				'maxUpload'         => $max_upload,
				'maxUploadMB'       => $max_upload_mb,
				'baseDirName'       => Paths::folder_name(),
				'allowedExt'        => implode( ',', File_Validator::allowed_extensions() ),
				'chunkSize'         => (string) $settings['chunk_size'],
				'defaultTarget'     => (string) $settings['default_target_folder'],
				'importDestination' => (string) $settings['import_destination'],
				'canDelete'         => Capabilities::can( 'delete' ),
				'canImport'         => Capabilities::can( 'import' ),
				'canUpload'         => Capabilities::can( 'upload' ),
				'restUrl'           => rest_url( Rest_API::NAMESPACE ),
				'restNonce'         => wp_create_nonce( 'wp_rest' ),
				'i18n'              => array(
					'fileTypeNotAllowed' => __( 'File type not allowed.', 'medianest-upload-manager' ),
					'uploading'          => __( 'Uploading...', 'medianest-upload-manager' ),
					'refreshing'         => __( 'Refreshing...', 'medianest-upload-manager' ),
					'importing'          => __( 'Importing...', 'medianest-upload-manager' ),
					'imported'           => __( 'Imported', 'medianest-upload-manager' ),
					'uploadError'        => __( 'Upload failed.', 'medianest-upload-manager' ),
					'importError'        => __( 'Import failed.', 'medianest-upload-manager' ),
					'requestFailed'      => __( 'Request failed.', 'medianest-upload-manager' ),
					'refreshFailed'      => __( 'Failed to refresh the file list.', 'medianest-upload-manager' ),
					'noFilesSelected'    => __( 'No files selected.', 'medianest-upload-manager' ),
					'import'             => __( 'Import', 'medianest-upload-manager' ),
					'edit'               => __( 'Edit', 'medianest-upload-manager' ),
					'uploadCompleteOk'   => __( 'OK', 'medianest-upload-manager' ),
					'delete'             => __( 'Delete', 'medianest-upload-manager' ),
					'rename'             => __( 'Rename', 'medianest-upload-manager' ),
					'move'               => __( 'Move', 'medianest-upload-manager' ),
					'preview'            => __( 'Preview', 'medianest-upload-manager' ),
					'copyUrl'            => __( 'Copy URL', 'medianest-upload-manager' ),
					'copied'             => __( 'Copied!', 'medianest-upload-manager' ),
					'copyFailed'         => __( 'Could not copy URL. Use the dialog to copy manually.', 'medianest-upload-manager' ),
					'importSelected'     => __( 'Import selected', 'medianest-upload-manager' ),
					'importFolder'       => __( 'Import folder', 'medianest-upload-manager' ),
					'selectAll'          => __( 'Select all files', 'medianest-upload-manager' ),
					'confirmDelete'      => __( 'Delete this item?', 'medianest-upload-manager' ),
					'deleted'            => __( 'Deleted', 'medianest-upload-manager' ),
					'renamed'            => __( 'Renamed', 'medianest-upload-manager' ),
					'moved'              => __( 'Moved', 'medianest-upload-manager' ),
					'searchPlaceholder'  => __( 'Search files...', 'medianest-upload-manager' ),
					'filterAll'          => __( 'All types', 'medianest-upload-manager' ),
					'filterImages'       => __( 'Images', 'medianest-upload-manager' ),
					'filterPdf'          => __( 'PDF', 'medianest-upload-manager' ),
					'filterMedia'        => __( 'Audio/Video', 'medianest-upload-manager' ),
					'activityLog'        => __( 'Activity log', 'medianest-upload-manager' ),
					'pause'              => __( 'Pause', 'medianest-upload-manager' ),
					'resume'             => __( 'Resume', 'medianest-upload-manager' ),
					'cancel'             => __( 'Cancel', 'medianest-upload-manager' ),
					'uploadFolder'       => __( 'Upload folder', 'medianest-upload-manager' ),
					'bulkImportDone'     => __( 'Bulk import completed.', 'medianest-upload-manager' ),
					'alreadyImported'    => __( 'Already imported', 'medianest-upload-manager' ),
					'closePreview'       => __( 'Close', 'medianest-upload-manager' ),
					'newNamePrompt'      => __( 'Enter new name:', 'medianest-upload-manager' ),
					'moveToPrompt'       => __( 'Move to folder (relative path):', 'medianest-upload-manager' ),
					'noActivity'         => __( 'No activity yet.', 'medianest-upload-manager' ),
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
		if ( ! Capabilities::can( 'view' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'medianest-upload-manager' ) );
		}

		$default_target = Settings::get( 'default_target_folder', '' );
		$exts           = File_Validator::allowed_extensions();
		?>
		<div class="wrap mediupma-wrap">
			<h1><?php echo esc_html__( 'MediaNest Upload Manager', 'medianest-upload-manager' ); ?> <span class="mediupma-version">v<?php echo esc_html( MEDIUPMA_VERSION ); ?></span></h1>

			<div class="notice notice-info">
				<p><?php echo esc_html__( 'Uploaded files are stored in a dedicated uploads subfolder. Import them into the Media Library when ready.', 'medianest-upload-manager' ); ?></p>
				<p>
					<?php
					printf(
						/* translators: 1: size, 2: extensions */
						esc_html__( 'Server max upload: %1$s MB. Allowed: %2$s', 'medianest-upload-manager' ),
						esc_html( (string) round( wp_max_upload_size() / 1024 / 1024, 2 ) ),
						esc_html( implode( ', ', $exts ) )
					);
					?>
				</p>
			</div>

			<div class="mediupma-grid">
				<div class="mediupma-card">
					<h2><?php echo esc_html__( 'Upload', 'medianest-upload-manager' ); ?></h2>

					<div class="mediupma-row">
						<label for="mediupma-target-path"><?php echo esc_html__( 'Target folder (optional)', 'medianest-upload-manager' ); ?></label>
						<input type="text" id="mediupma-target-path" class="regular-text" value="<?php echo esc_attr( (string) $default_target ); ?>" placeholder="<?php echo esc_attr__( 'e.g. invoices/2026', 'medianest-upload-manager' ); ?>" />
					</div>

					<div id="mediupma-uploader" class="mediupma-uploader-actions">
						<button id="mediupma-browse" class="button button-primary" type="button"><?php echo esc_html__( 'Select files', 'medianest-upload-manager' ); ?></button>
						<button id="mediupma-browse-folder" class="button" type="button"><?php echo esc_html__( 'Upload folder', 'medianest-upload-manager' ); ?></button>
						<button id="mediupma-start" class="button" type="button"><?php echo esc_html__( 'Start upload', 'medianest-upload-manager' ); ?></button>
						<button id="mediupma-pause" class="button" type="button"><?php echo esc_html__( 'Pause', 'medianest-upload-manager' ); ?></button>
						<button id="mediupma-cancel-upload" class="button" type="button"><?php echo esc_html__( 'Cancel', 'medianest-upload-manager' ); ?></button>
						<input type="file" id="mediupma-folder-input" webkitdirectory directory multiple hidden />
					</div>

					<div class="mediupma-progress">
						<div class="mediupma-progress-bar" id="mediupma-progress-bar" style="width:0%"></div>
					</div>
					<div id="mediupma-status" class="mediupma-status" aria-live="polite"></div>
					<ul id="mediupma-filelist" class="mediupma-filelist"></ul>
				</div>

				<div class="mediupma-card">
					<h2><?php echo esc_html__( 'Directory browser', 'medianest-upload-manager' ); ?></h2>

					<div class="mediupma-toolbar">
						<input type="search" id="mediupma-search" class="regular-text" placeholder="<?php echo esc_attr__( 'Search files...', 'medianest-upload-manager' ); ?>" />
						<select id="mediupma-filter">
							<option value="all"><?php echo esc_html__( 'All types', 'medianest-upload-manager' ); ?></option>
							<option value="image"><?php echo esc_html__( 'Images', 'medianest-upload-manager' ); ?></option>
							<option value="pdf"><?php echo esc_html__( 'PDF', 'medianest-upload-manager' ); ?></option>
							<option value="media"><?php echo esc_html__( 'Audio/Video', 'medianest-upload-manager' ); ?></option>
						</select>
						<button id="mediupma-refresh" class="button" type="button"><?php echo esc_html__( 'Refresh', 'medianest-upload-manager' ); ?></button>
						<button id="mediupma-import-selected" class="button button-primary" type="button"><?php echo esc_html__( 'Import selected', 'medianest-upload-manager' ); ?></button>
						<label class="mediupma-select-all-label"><input type="checkbox" id="mediupma-select-all" /> <?php echo esc_html__( 'Select all', 'medianest-upload-manager' ); ?></label>
					</div>

					<div id="mediupma-tree" class="mediupma-tree" role="tree" aria-label="<?php echo esc_attr__( 'MediaNest Upload Manager tree', 'medianest-upload-manager' ); ?>"></div>
				</div>
			</div>

			<div class="mediupma-card mediupma-activity-card">
				<h2><?php echo esc_html__( 'Activity log', 'medianest-upload-manager' ); ?></h2>
				<button id="mediupma-load-activity" class="button" type="button"><?php echo esc_html__( 'Load activity', 'medianest-upload-manager' ); ?></button>
				<ul id="mediupma-activity" class="mediupma-activity-list"></ul>
			</div>

			<div id="mediupma-preview-modal" class="mediupma-modal" hidden>
				<div class="mediupma-modal-backdrop"></div>
				<div class="mediupma-modal-content">
					<button type="button" class="mediupma-modal-close button">&times;</button>
					<div id="mediupma-preview-body"></div>
				</div>
			</div>
		</div>
		<?php
	}
}
