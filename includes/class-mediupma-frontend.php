<?php
/**
 * Frontend shortcode upload.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Frontend {
	/**
	 * Singleton.
	 *
	 * @var Frontend|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Frontend
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'medianest_upload', array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_ajax_mediupma_frontend_upload', array( $this, 'ajax_frontend_upload' ) );
	}

	/**
	 * Register frontend assets.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style(
			'mediupma-frontend',
			MEDIUPMA_PLUGIN_URL . 'assets/admin.css',
			array(),
			MEDIUPMA_VERSION
		);

		wp_register_script(
			'mediupma-frontend',
			MEDIUPMA_PLUGIN_URL . 'assets/frontend.js',
			array( 'jquery' ),
			MEDIUPMA_VERSION,
			true
		);
	}

	/**
	 * Render upload shortcode.
	 *
	 * @param array<string, string> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Please log in to upload files.', 'medianest-upload-manager' ) . '</p>';
		}

		$atts = shortcode_atts(
			array(
				'folder' => '',
				'roles'  => '',
			),
			$atts,
			'medianest_upload'
		);

		if ( ! $this->user_can_frontend_upload( $atts['roles'] ) ) {
			return '<p>' . esc_html__( 'You do not have permission to upload files.', 'medianest-upload-manager' ) . '</p>';
		}

		$folder = sanitize_text_field( $atts['folder'] );
		if ( '' !== trim( $folder ) ) {
			$folder_check = Paths::sanitize_relative_path( $folder );
			if ( is_wp_error( $folder_check ) ) {
				return '<p>' . esc_html__( 'Invalid upload folder.', 'medianest-upload-manager' ) . '</p>';
			}
			$folder = $folder_check;
		} else {
			$folder = '';
		}

		wp_enqueue_style( 'mediupma-frontend' );
		wp_enqueue_script( 'mediupma-frontend' );

		wp_localize_script(
			'mediupma-frontend',
			'MEDIUPMA_FRONT',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( Admin::NONCE_ACTION ),
				'allowedExt' => implode( ',', File_Validator::allowed_extensions() ),
				'i18n'       => array(
					'uploading' => __( 'Uploading...', 'medianest-upload-manager' ),
					'success'   => __( 'Upload complete.', 'medianest-upload-manager' ),
					'error'     => __( 'Upload failed.', 'medianest-upload-manager' ),
					'select'    => __( 'Select files', 'medianest-upload-manager' ),
				),
			)
		);

		$token = $this->create_folder_token( $folder, $atts['roles'] );

		ob_start();
		?>
		<div class="mediupma-frontend-wrap" data-folder-token="<?php echo esc_attr( $token ); ?>">
			<input type="file" class="mediupma-frontend-input" multiple accept="<?php echo esc_attr( $this->accept_attr() ); ?>" />
			<button type="button" class="button mediupma-frontend-btn"><?php esc_html_e( 'Select files', 'medianest-upload-manager' ); ?></button>
			<div class="mediupma-frontend-status" aria-live="polite"></div>
			<ul class="mediupma-frontend-list"></ul>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Check frontend upload permission.
	 *
	 * @param string $roles_csv Comma-separated roles.
	 * @return bool
	 */
	private function user_can_frontend_upload( $roles_csv ) {
		if ( Capabilities::can( 'upload' ) ) {
			return true;
		}

		if ( '' === trim( (string) $roles_csv ) ) {
			return false;
		}

		$user = wp_get_current_user();
		$allowed = array_map( 'trim', explode( ',', (string) $roles_csv ) );
		return (bool) array_intersect( $user->roles, $allowed );
	}

	/**
	 * Build accept attribute for file input.
	 *
	 * @return string
	 */
	private function accept_attr() {
		$exts = File_Validator::allowed_extensions();
		$parts = array();
		foreach ( $exts as $ext ) {
			$parts[] = '.' . $ext;
		}
		return implode( ',', $parts );
	}

	/**
	 * AJAX: simple frontend file upload (non-chunked, smaller files).
	 *
	 * Target folder is taken from a signed shortcode token, not from the client.
	 *
	 * @return void
	 */
	public function ajax_frontend_upload() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'medianest-upload-manager' ) ), 403 );
		}

		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$token_raw = isset( $_POST['folderToken'] ) ? sanitize_text_field( wp_unslash( $_POST['folderToken'] ) ) : '';
		$token     = $this->verify_folder_token( $token_raw );
		if ( is_wp_error( $token ) ) {
			wp_send_json_error( array( 'message' => $token->get_error_message() ), 403 );
		}

		if ( ! $this->user_can_frontend_upload( $token['roles'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'medianest-upload-manager' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file = isset( $_FILES['file'] ) ? $_FILES['file'] : null;
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file provided.', 'medianest-upload-manager' ) ), 400 );
		}

		$name   = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		$result = Uploader::instance()->store_simple_upload( $file, $name, (string) $token['folder'] );
		if ( is_wp_error( $result ) ) {
			$status = ( 'mediupma_duplicate' === $result->get_error_code() ) ? 409 : 400;
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Create a signed folder token for a shortcode instance.
	 *
	 * @param string $folder Target folder.
	 * @param string $roles  Allowed roles CSV.
	 * @return string
	 */
	private function create_folder_token( $folder, $roles ) {
		$payload = wp_json_encode(
			array(
				'uid'    => get_current_user_id(),
				'folder' => (string) $folder,
				'roles'  => sanitize_text_field( (string) $roles ),
				'exp'    => time() + DAY_IN_SECONDS,
			)
		);
		$sig = hash_hmac( 'sha256', (string) $payload, wp_salt( 'nonce' ) );
		return rtrim( strtr( base64_encode( (string) $payload ), '+/', '-_' ), '=' ) . '.' . $sig; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Verify a signed folder token.
	 *
	 * @param string $token Token string.
	 * @return array{folder: string, roles: string}|\WP_Error
	 */
	private function verify_folder_token( $token ) {
		$parts = explode( '.', (string) $token );
		if ( 2 !== count( $parts ) ) {
			return new \WP_Error( 'mediupma_bad_token', __( 'Permission denied.', 'medianest-upload-manager' ) );
		}

		$encoded = strtr( $parts[0], '-_', '+/' );
		$pad     = strlen( $encoded ) % 4;
		if ( $pad ) {
			$encoded .= str_repeat( '=', 4 - $pad );
		}

		$payload = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! is_string( $payload ) || '' === $payload ) {
			return new \WP_Error( 'mediupma_bad_token', __( 'Permission denied.', 'medianest-upload-manager' ) );
		}

		$expected = hash_hmac( 'sha256', $payload, wp_salt( 'nonce' ) );
		if ( ! hash_equals( $expected, (string) $parts[1] ) ) {
			return new \WP_Error( 'mediupma_bad_token', __( 'Permission denied.', 'medianest-upload-manager' ) );
		}

		$data = json_decode( $payload, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'mediupma_bad_token', __( 'Permission denied.', 'medianest-upload-manager' ) );
		}

		if ( (int) ( $data['uid'] ?? 0 ) !== get_current_user_id() ) {
			return new \WP_Error( 'mediupma_bad_token', __( 'Permission denied.', 'medianest-upload-manager' ) );
		}

		if ( (int) ( $data['exp'] ?? 0 ) < time() ) {
			return new \WP_Error( 'mediupma_bad_token', __( 'Permission denied.', 'medianest-upload-manager' ) );
		}

		$folder = isset( $data['folder'] ) ? (string) $data['folder'] : '';
		if ( '' !== $folder ) {
			$folder_check = Paths::sanitize_relative_path( $folder );
			if ( is_wp_error( $folder_check ) ) {
				return $folder_check;
			}
			$folder = $folder_check;
		}

		return array(
			'folder' => $folder,
			'roles'  => isset( $data['roles'] ) ? sanitize_text_field( (string) $data['roles'] ) : '',
		);
	}
}
