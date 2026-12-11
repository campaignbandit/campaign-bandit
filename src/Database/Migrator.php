<?php
/**
 * Installs and upgrades a schema with dbDelta.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Database;

/**
 * Asked on activation and on every load, because activation hooks don't run on plugin
 * updates. It does work only when the stored version is behind.
 */
final class Migrator {

	/** How long to leave a failed install alone before an admin request tries again. */
	private const RETRY_AFTER = 300;

	/**
	 * Install or upgrade the schema if the stored version is older.
	 *
	 * The version is stored only once every table is known to exist. dbDelta's return
	 * value describes what it meant to do, not what the database did, so a database
	 * user that may not create tables used to leave the schema marked as installed
	 * with nothing behind it, and nothing ever tried again. Now a failed run leaves the
	 * version unset, records which tables are missing for the notice, and is retried
	 * from an admin request -- never on a visitor's page view -- a few minutes later.
	 *
	 * Nothing is printed: this runs during activation, where any output is reported as
	 * "unexpected output". Database errors still reach the log.
	 *
	 * @param SchemaDefinition $schema Schema to apply.
	 * @return bool Whether an upgrade ran and succeeded.
	 */
	public static function maybe_upgrade( SchemaDefinition $schema ): bool {
		if ( self::installed( $schema ) ) {
			return false;
		}
		$failed = get_option( self::failure_option( $schema ), null );
		if ( is_array( $failed ) && ( ! is_admin() || time() - (int) ( $failed['at'] ?? 0 ) < self::RETRY_AFTER ) ) {
			return false;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$shown   = $wpdb->hide_errors();
		$missing = array();
		foreach ( $schema->tables( $wpdb->prefix, $wpdb->get_charset_collate() ) as $table => $sql ) {
			dbDelta( $sql );
			if ( ! self::table_exists( (string) $table ) ) {
				$missing[] = (string) $table;
				continue;
			}
			self::drop_old_indexes( (string) $table, self::declared_indexes( $sql ) );
		}
		if ( $shown ) {
			$wpdb->show_errors();
		}

		if ( array() !== $missing ) {
			update_option(
				self::failure_option( $schema ),
				array(
					'at'     => time(),
					'tables' => $missing,
				),
				false
			);
			return false;
		}

		delete_option( self::failure_option( $schema ) );
		update_option( $schema->option_name(), $schema->version(), false );
		return true;
	}

	/**
	 * Whether this version of the schema is in place.
	 *
	 * @param SchemaDefinition $schema Schema.
	 */
	public static function installed( SchemaDefinition $schema ): bool {
		return (int) get_option( $schema->option_name(), 0 ) >= $schema->version();
	}

	/**
	 * The tables the last attempt could not create, or none.
	 *
	 * @param SchemaDefinition $schema Schema.
	 * @return string[]
	 */
	public static function missing_tables( SchemaDefinition $schema ): array {
		$failed = get_option( self::failure_option( $schema ), null );
		$tables = is_array( $failed ) ? ( $failed['tables'] ?? array() ) : array();
		return array_values( array_filter( is_array( $tables ) ? $tables : array(), 'is_string' ) );
	}

	/**
	 * Where a failed attempt is remembered.
	 *
	 * @param SchemaDefinition $schema Schema.
	 */
	private static function failure_option( SchemaDefinition $schema ): string {
		return $schema->option_name() . '_failed';
	}

	/**
	 * Whether the database has this table.
	 *
	 * @param string $table Full table name.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// Some servers fold table names to lower case.
		return is_string( $found ) && 0 === strcasecmp( $found, $table );
	}

	/**
	 * Index names a CREATE TABLE statement declares (PRIMARY not included).
	 *
	 * @param string $sql CREATE TABLE statement in dbDelta format.
	 * @return string[]
	 */
	public static function declared_indexes( string $sql ): array {
		preg_match_all( '/^\s*(?:UNIQUE\s+|FULLTEXT\s+|SPATIAL\s+)?(?:KEY|INDEX)\s+`?(\w+)`?\s*\(/mi', $sql, $matches );
		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Drop indexes a table has that its definition no longer declares. dbDelta adds
	 * indexes but never removes them, so an index replaced by a wider one would stay and
	 * keep its old rule: an old unique key on metrics merged rows the new one keeps apart.
	 *
	 * @param string   $table    Full table name.
	 * @param string[] $declared Index names the definition declares.
	 */
	private static function drop_old_indexes( string $table, array $declared ): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$have = array_unique( array_column( is_array( $rows ) ? $rows : array(), 'Key_name' ) );
		foreach ( array_diff( $have, $declared, array( 'PRIMARY' ) ) as $index ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i', $table, $index ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
	}

	/**
	 * Drop every table in the schema and forget its version.
	 *
	 * @param SchemaDefinition $schema Schema to remove.
	 */
	public static function drop( SchemaDefinition $schema ): void {
		global $wpdb;

		foreach ( array_keys( $schema->tables( $wpdb->prefix, '' ) ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}

		delete_option( $schema->option_name() );
		delete_option( self::failure_option( $schema ) );
	}
}
