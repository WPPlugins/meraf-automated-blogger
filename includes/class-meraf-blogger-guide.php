<?php
/**
 * The setup guide's words about Claude: the prompts to copy, the task's
 * frequency, and the labels of Claude's own screens.
 *
 * Claude's screens change; everything that names them is in this one
 * class, with the date it was last checked, so a change in Claude means a
 * change here. Checked against Anthropic's help pages on 16 Nov 2026:
 * "Get started with Claude Cowork" (Manual, Auto and Skip; a connector
 * tool's Always allow, Needs approval or Blocked) and "Schedule recurring
 * tasks in Claude Cowork" (Scheduled → New task → Set up manually; hourly,
 * daily, weekly, on weekdays or manually).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Guide text.
 */
final class MERAF_Blogger_Guide {

	/**
	 * When the steps were last checked against Claude's screens.
	 */
	public const CHECKED = '2026-11-16';

	/**
	 * Anthropic's pages the guide points to.
	 */
	public const CONNECTORS_URL   = 'https://claude.ai/customize/connectors';
	public const CLAUDE_URL       = 'https://claude.ai/';
	public const HELP_CONNECTORS  = 'https://claude.com/docs/connectors/custom/remote-mcp';
	public const HELP_SCHEDULED   = 'https://support.claude.com/en/articles/13854387-schedule-recurring-tasks-in-claude-cowork';
	public const HELP_PERMISSIONS = 'https://support.claude.com/en/articles/13345190-get-started-with-claude-cowork';
	public const HELP_SKILLS      = 'https://support.claude.com/en/articles/12512198-how-to-create-custom-skills';

	/**
	 * The connector's suggested name: "<website> Blogger".
	 */
	public static function connector_name(): string {
		return sprintf(
			/* translators: %s: the website's name */
			__( '%s Blogger', 'meraf-automated-blogger' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);
	}

	/**
	 * The prompt that checks the connection.
	 */
	public static function test_prompt(): string {
		/* translators: %s: the connector's name */
		return sprintf( __( 'Using %s, show me the writing brief.', 'meraf-automated-blogger' ), self::connector_name() );
	}

	/**
	 * The prompt that has Claude learn the voice and readers (the plan, §4.9).
	 * In English: it's an instruction to Claude.
	 */
	public static function learn_prompt(): string {
		return sprintf(
			'Using %1$s, learn this website\'s voice and its readers. Call get-site-samples and study the website\'s own words. Then research its readers on the web: the questions they ask in forums, Q&A sites and reviews, the words they use, what they are trying to get done and what worries them. Then propose a voice guide with save-voice-guide and two to five reader groups with save-audience-profile. Describe what is really there; never invent facts about the business.',
			self::connector_name()
		);
	}

	/**
	 * The scheduled task's prompt. It never needs changing: the rules live
	 * in the plugin and arrive with each brief.
	 */
	public static function task_prompt(): string {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$most = (int) MERAF_Blogger_Settings::get( 'max_per_run' );

		return implode(
			"\n",
			[
				sprintf( 'Write the scheduled blog posts for %1$s with the "%2$s" connector.', $site, self::connector_name() ),
				'1. Call get-brief and follow it exactly. If its status is nothing_due or setting_up, stop and say why.',
				sprintf( '2. For each open slot it lists (at most %d this run): choose a focus keyword as the brief describes, check it with search-site, call reserve-slot, research it on the web, write the article, and call submit-post.', $most ),
				'3. If submit-post lists problems, fix them with revise-post.',
				'4. If a slot can\'t be filled well, call skip-slot with the reason. Never pad an article to fill a slot.',
				'5. End with a short summary of the articles you submitted.',
			]
		);
	}

	/**
	 * How often the Claude task should run, worked out from the plans.
	 *
	 * @return array{frequency: string, time: string, per_day: float, enough: bool, advice: string}
	 */
	public static function recommendation(): array {
		$plans    = MERAF_Blogger_Plans::enabled();
		$per_week = 0.0;
		$first    = null;
		$ahead    = 14;
		foreach ( $plans as $plan ) {
			$per_week += MERAF_Blogger_Schedule::per_week( $plan );
			foreach ( (array) $plan['times'] as $time ) {
				$first = null === $first || $time < $first ? (string) $time : $first;
			}
			$ahead = min( $ahead, (int) $plan['write_ahead'] );
		}

		$most    = max( 1, (int) MERAF_Blogger_Settings::get( 'max_per_run' ) );
		$per_day = $per_week / 7;

		if ( [] === $plans ) {
			return [
				'frequency' => '',
				'time'      => '',
				'per_day'   => 0.0,
				'enough'    => true,
				'advice'    => __( 'Switch on a plan first: the task’s frequency is worked out from your plans.', 'meraf-automated-blogger' ),
			];
		}

		// A run a few hours before the day's first slot, so a missed run
		// can still be noticed (the empty-slot email goes 12 hours ahead).
		$hour = null === $first ? 5 : ( (int) substr( $first, 0, 2 ) + 24 - 4 ) % 24;
		$time = sprintf( '%02d:00', $hour );

		if ( $per_day <= $most ) {
			return [
				'frequency' => 'daily',
				'time'      => $time,
				'per_day'   => $per_day,
				'enough'    => true,
				'advice'    => sprintf(
					/* translators: 1: a time, 2: the earliest slot time */
					__( 'Daily, at %1$s: a few hours before your first slot of the day (%2$s). One run a day writes everything your plans need.', 'meraf-automated-blogger' ),
					$time,
					(string) $first
				),
			];
		}

		$needed = (int) ceil( $per_day );

		return [
			'frequency' => 'daily',
			'time'      => $time,
			'per_day'   => $per_day,
			'enough'    => false,
			'advice'    => sprintf(
				/* translators: 1: articles a day the plans need, 2: articles per run allowed, 3: suggested articles per run */
				__( 'Your plans need about %1$s articles a day, and one daily run writes at most %2$d. Raise “Most articles per run” in Settings to %3$d, or run the task hourly (each run then writes what’s due). Your Claude plan’s usage limits apply to each run.', 'meraf-automated-blogger' ),
				number_format_i18n( $per_day, 1 ),
				$most,
				$needed
			),
		];
	}
}
