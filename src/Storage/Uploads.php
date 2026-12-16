<?php
/**
 * Upload folder for original spreadsheets.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Storage;

use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Exception\ImportException;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Reader\FileTypeDetector;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\Source;

/**
 * Keeps temporary uploads out of the media library, with direct access denied.
 */
final class Uploads {

	/**
	 * Folder name inside uploads.
	 *
	 * @var string
	 */
	const DIR = 'cokama-spreadsheet-tables';

	/**
	 * Byte cap for an upload (same as the engine default).
	 *
	 * @var int
	 */
	const MAX_BYTES = 10485760;

	/**
	 * Absolute directory path.
	 *
	 * @return string
	 */
	public function dir() {
		$uploads = wp_upload_dir( null, false );
		$base    = (string) $uploads['basedir'];

		return trailingslashit( $base ) . self::DIR;
	}

	/**
	 * Create the folder and drop the guard files in.
	 *
	 * @return bool
	 */
	public function protect() {
		$dir = $this->dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Guard file in the plugin's own upload folder.
		}

		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			$rules = "# Deny direct access to imported spreadsheets.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";
			file_put_contents( $htaccess, $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Guard file in the plugin's own upload folder.
		}

		return true;
	}

	/**
	 * Move an uploaded file into the guarded folder under a random name.
	 *
	 * The type is decided from the bytes, never the extension.
	 *
	 * @param array<string,mixed> $file Entry from $_FILES.
	 * @throws ImportException When the upload is unusable.
	 * @return array<string,string> Keys: path, name, type.
	 */
	public function store( array $file ) {
		if ( ! isset( $file['tmp_name'], $file['name'] ) || ! is_string( $file['tmp_name'] ) ) {
			throw new ImportException( esc_html__( 'No file was uploaded.', 'cokama-spreadsheet-tables' ) );
		}
		if ( ! empty( $file['error'] ) ) {
			throw new ImportException( esc_html( $this->error_message( (int) $file['error'] ) ) );
		}
		if ( ! is_uploaded_file( $file['tmp_name'] ) && ! defined( 'WP_TESTS_DIR' ) ) {
			throw new ImportException( esc_html__( 'The upload could not be read.', 'cokama-spreadsheet-tables' ) );
		}

		$name = sanitize_file_name( (string) $file['name'] );
		$size = isset( $file['size'] ) ? (int) $file['size'] : (int) filesize( $file['tmp_name'] );
		if ( $size <= 0 ) {
			throw new ImportException( esc_html__( 'That file is empty.', 'cokama-spreadsheet-tables' ) );
		}
		if ( $size > self::MAX_BYTES ) {
			throw new ImportException(
				sprintf(
					/* translators: %s: size in megabytes. */
					esc_html__( 'That file is larger than the %s MB import limit.', 'cokama-spreadsheet-tables' ),
					esc_html( (string) round( self::MAX_BYTES / 1048576, 1 ) )
				)
			);
		}

		$bytes = (string) file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the upload to sniff its real type.
		$type  = FileTypeDetector::detect( $bytes, $name );
		if ( ! in_array( $type, array( Source::TYPE_XLSX, Source::TYPE_XLS, Source::TYPE_ODS, Source::TYPE_CSV, Source::TYPE_JSON ), true ) ) {
			throw new ImportException( esc_html__( 'That is not a spreadsheet, CSV or JSON file.', 'cokama-spreadsheet-tables' ) );
		}

		$this->protect();

		$extension = pathinfo( $name, PATHINFO_EXTENSION );
		$extension = '' === $extension ? 'dat' : strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $extension ) );
		$target    = trailingslashit( $this->dir() ) . 'cokama-st-' . wp_generate_password( 24, false, false ) . '.' . $extension;

		if ( ! @rename( $file['tmp_name'], $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename -- Moving the upload into the guarded folder.
			if ( ! @copy( $file['tmp_name'], $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_copy -- Moving the upload into the guarded folder on hosts that cannot rename across filesystems.
				throw new ImportException( esc_html__( 'The file could not be saved.', 'cokama-spreadsheet-tables' ) );
			}
		}

		return array(
			'path' => $target,
			'name' => $name,
			'type' => $type,
		);
	}

	/**
	 * Whether a path is inside this plugin's upload folder.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public function is_ours( $path ) {
		$real  = realpath( (string) $path );
		$guard = realpath( $this->dir() );
		if ( false === $real || false === $guard ) {
			return false;
		}

		return 0 === strpos( $real, trailingslashit( $guard ) ) && is_file( $real );
	}

	/**
	 * Remove leftover uploads older than a day.
	 *
	 * Skipped entirely when the site keeps original files, so a kept file is
	 * never mistaken for a leftover.
	 *
	 * @return void
	 */
	public function cleanup_old() {
		if ( \Cokama\SpreadsheetTables\Support\Config::get( 'keep_files', false ) ) {
			return;
		}

		$dir = $this->dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$cutoff = time() - DAY_IN_SECONDS;
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			$file = (string) $file;
			if ( ! is_file( $file ) || in_array( basename( $file ), array( 'index.php', '.htaccess' ), true ) ) {
				continue;
			}
			$modified = (int) filemtime( $file );
			if ( $modified > 0 && $modified < $cutoff ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Delete a stored file.
	 *
	 * @param string $path Absolute path.
	 * @return void
	 */
	public function delete( $path ) {
		$path = (string) $path;
		if ( '' === $path ) {
			return;
		}

		$real  = realpath( $path );
		$guard = realpath( $this->dir() );
		if ( false === $real || false === $guard || 0 !== strpos( $real, $guard ) ) {
			return;
		}

		if ( is_file( $real ) ) {
			wp_delete_file( $real );
		}
	}

	/**
	 * Human message for a PHP upload error code.
	 *
	 * @param int $code Error code.
	 * @return string
	 */
	private function error_message( $code ) {
		if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) {
			return __( 'That file is larger than this server accepts.', 'cokama-spreadsheet-tables' );
		}
		if ( UPLOAD_ERR_NO_FILE === $code ) {
			return __( 'No file was uploaded.', 'cokama-spreadsheet-tables' );
		}

		return __( 'The upload failed. Please try again.', 'cokama-spreadsheet-tables' );
	}

	/**
	 * Remove the whole folder (uninstall only).
	 *
	 * @return void
	 */
	public function uninstall() {
		$dir = $this->dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}

		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			$file = (string) $file;
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}

		if ( wp_is_writable( $dir ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Uninstall removes the plugin's own upload folder.
		}
	}
}
