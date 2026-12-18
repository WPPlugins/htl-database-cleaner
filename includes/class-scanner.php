<?php
/**
 * Scanner.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

use HTL_DB_Cleaner\Items\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Counts every cleanup item and remembers the result, so the dashboard
 * opens quickly on large databases. The review screen always recounts.
 */
final class Scanner {

	const OPTION = 'htldbc_scan';

	/**
	 * Registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param Registry $registry Registry.
	 */
	public function __construct( Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Counts all items now and stores the result.
	 *
	 * @return array{time:int, duration:float, counts:array<string,int>, errors:array<string,string>}
	 */
	public function scan(): array {
		global $wpdb;

		$start  = microtime( true );
		$counts = array();
		$errors = array();

		foreach ( $this->registry->all() as $id => $item ) {
			$counts[ $id ] = $item->count();

			if ( '' !== $wpdb->last_error ) {
				$errors[ $id ] = $wpdb->last_error;
				$wpdb->flush();
			}
		}

		$scan = array(
			'time'     => time(),
			'duration' => round( microtime( true ) - $start, 2 ),
			'counts'   => $counts,
			'errors'   => $errors,
		);

		update_option( self::OPTION, $scan, false );

		return $scan;
	}

	/**
	 * Last stored scan, or null.
	 *
	 * @return array{time:int, duration:float, counts:array<string,int>, errors:array<string,string>}|null
	 */
	public function last(): ?array {
		$scan = get_option( self::OPTION );

		if ( ! is_array( $scan ) || ! isset( $scan['time'], $scan['counts'] ) || ! is_array( $scan['counts'] ) ) {
			return null;
		}

		$scan['errors'] = isset( $scan['errors'] ) && is_array( $scan['errors'] ) ? $scan['errors'] : array();

		return $scan;
	}

	/**
	 * Last scan, scanning first if there is none.
	 *
	 * @return array{time:int, duration:float, counts:array<string,int>, errors:array<string,string>}
	 */
	public function get(): array {
		$scan = $this->last();

		return null === $scan ? $this->scan() : $scan;
	}

	/**
	 * Total rows found in a scan.
	 *
	 * @param array<string, mixed> $scan Scan.
	 * @return int
	 */
	public static function total( array $scan ): int {
		return (int) array_sum( array_map( 'intval', (array) $scan['counts'] ) );
	}
}
