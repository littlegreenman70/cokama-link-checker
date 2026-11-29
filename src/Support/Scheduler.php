<?php
/**
 * Optional weekly scan, one batch of 5 every 5 minutes (LC9).
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * WP-Cron hooks.
 */
final class Scheduler {

	const WEEKLY_HOOK = 'iwielc_weekly_scan';
	const BATCH_HOOK  = 'iwielc_cron_batch';
	const SCHEDULE    = 'iwielc_five_minutes';

	/**
	 * @return void
	 */
	public static function hooks() {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- LC9 requires a five-minute batch tick.
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( self::WEEKLY_HOOK, array( self::class, 'start_weekly' ) );
		add_action( self::BATCH_HOOK, array( self::class, 'run_batch' ) );
	}

	/**
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS, // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- LC9: one batch of 5 every 5 minutes.
			'display'  => __( 'Every five minutes (iWorks.ie Link Checker)', 'iworksie-link-checker' ),
		);
		return $schedules;
	}

	/**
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
	 * @return void
	 */
	public static function start_weekly() {
		$settings = Settings::get();
		if ( empty( $settings['schedule'] ) ) {
			return;
		}
		Store::start_scan();
		if ( false === wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_event( time() + 10, self::SCHEDULE, self::BATCH_HOOK );
		}
	}

	/**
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
	 * @return void
	 */
	public static function clear_all() {
		self::sync( false );
		wp_clear_scheduled_hook( self::WEEKLY_HOOK );
		wp_clear_scheduled_hook( self::BATCH_HOOK );
	}
}
