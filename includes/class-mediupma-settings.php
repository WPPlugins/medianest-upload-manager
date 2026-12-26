<?php
/**
 * Plugin settings.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {
	/**
	 * Option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'mediupma_settings';

	/**
	 * Singleton.
	 *
	 * @var Settings|null
	 */
	private static $instance = null;

	/**
	 * Cached settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Get instance.
	 *
	 * @return Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'register_settings_page' ), 20 );
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'base_folder_name'              => Paths::BASE_DIRNAME,
			'default_target_folder'         => '',
			'allowed_extensions'            => array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'pdf', 'mp4', 'webm', 'mp3', 'wav' ),
			'chunk_size'                    => '5mb',
			'duplicate_handling'            => 'rename',
			'import_destination'            => 'staging',
			'auto_title_from_filename'      => true,
			'auto_delete_after_import_days' => 0,
			'enable_activity_log'           => true,
			'enable_rest_api'               => true,
			'enable_webhooks'               => false,
			'webhook_url'                   => '',
			'roles_upload'                  => array( 'administrator', 'editor' ),
			'roles_import'                  => array( 'administrator', 'editor' ),
			'roles_delete'                  => array( 'administrator' ),
			'uninstall_delete_files'        => false,
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		self::$cache = wp_parse_args( $stored, self::defaults() );
		return self::$cache;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Update settings.
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 * @return bool
	 */
	public static function update( $settings ) {
		$merged = wp_parse_args( $settings, self::get_all() );
		self::$cache = $merged;
		return update_option( self::OPTION_KEY, $merged );
	}

	/**
	 * Clear settings cache.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$cache = null;
	}

	/**
	 * Get base folder name from settings.
	 *
	 * @return string
	 */
	public static function base_folder_name() {
		$name = sanitize_file_name( (string) self::get( 'base_folder_name', Paths::BASE_DIRNAME ) );
		return '' !== $name ? $name : Paths::BASE_DIRNAME;
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'mediupma_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			return self::defaults();
		}

		$defaults = self::defaults();
		$clean    = array();

		$clean['base_folder_name'] = sanitize_file_name( (string) ( $input['base_folder_name'] ?? $defaults['base_folder_name'] ) );
		if ( '' === $clean['base_folder_name'] ) {
			$clean['base_folder_name'] = $defaults['base_folder_name'];
		}

		$clean['default_target_folder'] = sanitize_text_field( (string) ( $input['default_target_folder'] ?? '' ) );

		$ext_raw = $input['allowed_extensions'] ?? $defaults['allowed_extensions'];
		if ( is_string( $ext_raw ) ) {
			$ext_raw = array_map( 'trim', explode( ',', $ext_raw ) );
		}
		$clean['allowed_extensions'] = array_values(
			array_filter(
				array_map(
					static function ( $ext ) {
						return strtolower( sanitize_key( (string) $ext ) );
					},
					is_array( $ext_raw ) ? $ext_raw : $defaults['allowed_extensions']
				)
			)
		);
		if ( empty( $clean['allowed_extensions'] ) ) {
			$clean['allowed_extensions'] = $defaults['allowed_extensions'];
		}

		$chunk = sanitize_text_field( (string) ( $input['chunk_size'] ?? '5mb' ) );
		$clean['chunk_size'] = preg_match( '/^\d+[kmg]b$/i', $chunk ) ? strtolower( $chunk ) : '5mb';

		$dup = sanitize_key( (string) ( $input['duplicate_handling'] ?? 'rename' ) );
		$clean['duplicate_handling'] = in_array( $dup, array( 'skip', 'rename', 'overwrite' ), true ) ? $dup : 'rename';

		$dest = sanitize_key( (string) ( $input['import_destination'] ?? 'staging' ) );
		$clean['import_destination'] = in_array( $dest, array( 'staging', 'wp_standard' ), true ) ? $dest : 'staging';

		$clean['auto_title_from_filename']      = ! empty( $input['auto_title_from_filename'] );
		$clean['auto_delete_after_import_days'] = max( 0, absint( $input['auto_delete_after_import_days'] ?? 0 ) );
		$clean['enable_activity_log']           = ! empty( $input['enable_activity_log'] );
		$clean['enable_rest_api']               = ! empty( $input['enable_rest_api'] );
		$clean['enable_webhooks']               = ! empty( $input['enable_webhooks'] );
		$clean['webhook_url']                   = Hooks::sanitize_webhook_url( (string) ( $input['webhook_url'] ?? '' ) );
		$clean['uninstall_delete_files']        = ! empty( $input['uninstall_delete_files'] );

		foreach ( array( 'roles_upload', 'roles_import', 'roles_delete' ) as $role_key ) {
			$roles = $input[ $role_key ] ?? $defaults[ $role_key ];
			$clean[ $role_key ] = is_array( $roles ) ? array_map( 'sanitize_key', $roles ) : $defaults[ $role_key ];
		}

		self::clear_cache();
		Capabilities::sync_access_caps();
		return $clean;
	}

	/**
	 * Register settings submenu page.
	 *
	 * @return void
	 */
	public function register_settings_page() {
		add_submenu_page(
			'upload.php',
			__( 'MediaNest Settings', 'medianest-upload-manager' ),
			__( 'MediaNest Settings', 'medianest-upload-manager' ),
			'manage_options',
			'mediupma-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'medianest-upload-manager' ) );
		}

		$s       = self::get_all();
		$roles   = wp_roles()->get_names();
		$ext_str = implode( ',', $s['allowed_extensions'] );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'MediaNest Upload Manager Settings', 'medianest-upload-manager' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'mediupma_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mediupma-base-folder"><?php esc_html_e( 'Base folder name', 'medianest-upload-manager' ); ?></label></th>
						<td><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[base_folder_name]" id="mediupma-base-folder" type="text" class="regular-text" value="<?php echo esc_attr( (string) $s['base_folder_name'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="mediupma-default-target"><?php esc_html_e( 'Default target folder', 'medianest-upload-manager' ); ?></label></th>
						<td><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_target_folder]" id="mediupma-default-target" type="text" class="regular-text" value="<?php echo esc_attr( (string) $s['default_target_folder'] ); ?>" placeholder="invoices/2026" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="mediupma-extensions"><?php esc_html_e( 'Allowed extensions', 'medianest-upload-manager' ); ?></label></th>
						<td><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[allowed_extensions]" id="mediupma-extensions" type="text" class="large-text" value="<?php echo esc_attr( $ext_str ); ?>" /><p class="description"><?php esc_html_e( 'Comma-separated list, e.g. jpg,png,pdf,mp4', 'medianest-upload-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="mediupma-chunk-size"><?php esc_html_e( 'Chunk size', 'medianest-upload-manager' ); ?></label></th>
						<td><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[chunk_size]" id="mediupma-chunk-size" type="text" class="regular-text" value="<?php echo esc_attr( (string) $s['chunk_size'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Duplicate handling', 'medianest-upload-manager' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[duplicate_handling]">
								<option value="rename" <?php selected( $s['duplicate_handling'], 'rename' ); ?>><?php esc_html_e( 'Rename with timestamp', 'medianest-upload-manager' ); ?></option>
								<option value="skip" <?php selected( $s['duplicate_handling'], 'skip' ); ?>><?php esc_html_e( 'Skip upload', 'medianest-upload-manager' ); ?></option>
								<option value="overwrite" <?php selected( $s['duplicate_handling'], 'overwrite' ); ?>><?php esc_html_e( 'Overwrite existing', 'medianest-upload-manager' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Import destination', 'medianest-upload-manager' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[import_destination]">
								<option value="staging" <?php selected( $s['import_destination'], 'staging' ); ?>><?php esc_html_e( 'Keep in staging folder', 'medianest-upload-manager' ); ?></option>
								<option value="wp_standard" <?php selected( $s['import_destination'], 'wp_standard' ); ?>><?php esc_html_e( 'Move to WordPress uploads (YYYY/MM)', 'medianest-upload-manager' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Auto title from filename', 'medianest-upload-manager' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[auto_title_from_filename]" value="1" <?php checked( $s['auto_title_from_filename'] ); ?> /> <?php esc_html_e( 'Use filename as attachment title on import', 'medianest-upload-manager' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="mediupma-auto-delete"><?php esc_html_e( 'Auto-delete after import (days)', 'medianest-upload-manager' ); ?></label></th>
						<td><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[auto_delete_after_import_days]" id="mediupma-auto-delete" type="number" min="0" class="small-text" value="<?php echo esc_attr( (string) $s['auto_delete_after_import_days'] ); ?>" /><p class="description"><?php esc_html_e( '0 = disabled. Deletes staging file after N days post-import.', 'medianest-upload-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Activity log', 'medianest-upload-manager' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enable_activity_log]" value="1" <?php checked( $s['enable_activity_log'] ); ?> /> <?php esc_html_e( 'Enable activity log', 'medianest-upload-manager' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'REST API', 'medianest-upload-manager' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enable_rest_api]" value="1" <?php checked( $s['enable_rest_api'] ); ?> /> <?php esc_html_e( 'Enable REST API endpoints', 'medianest-upload-manager' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Webhooks', 'medianest-upload-manager' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enable_webhooks]" value="1" <?php checked( $s['enable_webhooks'] ); ?> /> <?php esc_html_e( 'Send webhook on upload/import/delete', 'medianest-upload-manager' ); ?></label><br />
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[webhook_url]" type="url" class="large-text" value="<?php echo esc_attr( (string) $s['webhook_url'] ); ?>" placeholder="https://example.com/webhook" />
							<p class="description"><?php esc_html_e( 'Only public HTTP or HTTPS URLs are allowed. Local and private network addresses are blocked.', 'medianest-upload-manager' ); ?></p>
						</td>
					</tr>
					<?php foreach ( array( 'roles_upload' => __( 'Roles: Upload', 'medianest-upload-manager' ), 'roles_import' => __( 'Roles: Import', 'medianest-upload-manager' ), 'roles_delete' => __( 'Roles: Delete', 'medianest-upload-manager' ) ) as $role_field => $label ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<td>
							<?php foreach ( $roles as $role_key => $role_name ) : ?>
								<label style="display:inline-block;margin-right:12px;">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $role_field ); ?>][]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, (array) $s[ $role_field ], true ) ); ?> />
									<?php echo esc_html( translate_user_role( $role_name ) ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall cleanup', 'medianest-upload-manager' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[uninstall_delete_files]" value="1" <?php checked( $s['uninstall_delete_files'] ); ?> /> <?php esc_html_e( 'Delete staging files when plugin is uninstalled', 'medianest-upload-manager' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
