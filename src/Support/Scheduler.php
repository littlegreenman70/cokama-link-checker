<?php
/**
 * Optional weekly scan, one batch of five every five minutes.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * WP-Cron hooks for the weekly background scan.
 */
final class Scheduler {

	const WEEKLY_HOOK = 'iwielc_weekly_scan';
	const BATCH_HOOK  = 'iwielc_cron_batch';
	const SCHEDULE    = 'iwielc_five_minutes';

	/**
	 * Register cron schedule and hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- five-minute batch tick for shared hosting.
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( self::WEEKLY_HOOK, array( self::class, 'start_weekly' ) );
		add_action( self::BATCH_HOOK, array( self::class, 'run_batch' ) );
	}

	/**
	 * Add the five-minute interval used between check batches.
	 *
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS, // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- one batch of five every five minutes.
			'display'  => __( 'Every five minutes (iWorks.ie Link Checker)', 'iworksie-link-checker' ),
		);
		return $schedules;
	}

	/**
	 * Enable or disable the weekly event.
	 *
	 * @param bool $enabled On.
	 * @return void
	 */
	public static function sync( $enabled ) {
		$next = wp_next_scheduled( self::WEEKLY_HOOK );
		if ( $enabled ) {
			if ( false === $next ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::WEEKLY_HOOK );
			}
			return;
		}
		if ( false !== $next ) {
			wp_unschedule_event( $next, self::WEEKLY_HOOK );
		}
		self::clear_batch();
	}

	/**
	 * Start a weekly scan unless a manual or paused scan is already running.
	 *
	 * @return void
	 */
	public static function start_weekly() {
		$settings = Settings::get();
		if ( empty( $settings['schedule'] ) ) {
			return;
		}
		$state = Store::state();
		$phase = isset( $state['phase'] ) ? (string) $state['phase'] : '';
		if ( '' !== $phase && 'done' !== $phase ) {
			$why = ! empty( $state['paused'] )
				? 'weekly scan skipped because a scan is paused'
				: 'weekly scan skipped because a scan is already in progress';
			update_option( 'iwielc_last_weekly_skip', $why, false );
			error_log( 'iWorks.ie Link Checker: ' . $why . '.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- requested skip reason for operators.
			return;
		}
		Store::start_scan();
		if ( false === wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_event( time() + 10, self::SCHEDULE, self::BATCH_HOOK );
		}
	}

	/**
	 * Run one polite batch from cron, then unschedule when finished.
	 *
	 * @return void
	 */
	public static function run_batch() {
		$state = Store::state();
		if ( empty( $state['phase'] ) || 'done' === $state['phase'] ) {
			self::clear_batch();
			return;
		}
		if ( ! empty( $state['paused'] ) ) {
			return;
		}
		Scanner::tick();
		$state = Store::state();
		if ( isset( $state['phase'] ) && 'done' === $state['phase'] ) {
			self::clear_batch();
		}
	}

	/**
	 * Human-readable next weekly run, or "Not scheduled."
	 *
	 * @return string Next run label.
	 */
	public static function next_run_label() {
		$next = wp_next_scheduled( self::WEEKLY_HOOK );
		if ( false === $next ) {
			return __( 'Not scheduled.', 'iworksie-link-checker' );
		}
		return sprintf(
			/* translators: %s: local datetime */
			__( 'Next weekly scan: %s', 'iworksie-link-checker' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next )
		);
	}

	/**
	 * Unschedule the five-minute batch event.
	 *
	 * @return void
	 */
	public static function clear_batch() {
		$ts = wp_next_scheduled( self::BATCH_HOOK );
		while ( false !== $ts ) {
			wp_unschedule_event( $ts, self::BATCH_HOOK );
			$ts = wp_next_scheduled( self::BATCH_HOOK );
		}
	}

	/**
	 * Unschedule weekly and batch events.
	 *
	 * @return void
	 */
	public static function clear_all() {
		self::sync( false );
		wp_clear_scheduled_hook( self::WEEKLY_HOOK );
		wp_clear_scheduled_hook( self::BATCH_HOOK );
	}
}
