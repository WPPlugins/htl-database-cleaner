<?php
/**
 * Cleanup item contract.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * One kind of database clutter that can be counted, previewed and removed.
 */
interface Item_Interface {

	/**
	 * Unique ID (lowercase letters and underscores).
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Name shown in the admin.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * One-sentence explanation in plain language.
	 *
	 * @return string
	 */
	public function description(): string;

	/**
	 * Group: posts, comments, transients or orphans.
	 *
	 * @return string
	 */
	public function group(): string;

	/**
	 * "safe" items are pre-selected; "review" items should be looked at first.
	 *
	 * @return string
	 */
	public function risk(): string;

	/**
	 * Whether the "keep the last N days" setting applies to this item.
	 *
	 * @return bool
	 */
	public function uses_age(): bool;

	/**
	 * Whether the item can be used on this site.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Number of rows that would be removed right now.
	 *
	 * @return int
	 */
	public function count(): int;

	/**
	 * Sample of what would be removed, newest first.
	 *
	 * @param int $limit Maximum rows.
	 * @return array<int, array{label:string, detail:string, date:string}>
	 */
	public function preview( int $limit ): array;

	/**
	 * Removes matching rows until done or until the deadline passes.
	 *
	 * @param float $deadline Unix time (microtime) to stop at.
	 * @return array{deleted:int, failed:int, error:string, timed_out:bool}
	 */
	public function clean( float $deadline ): array;
}
