<?php
/**
 * The approval screen: "Allow Claude to write for this website?"
 *
 * It lives inside wp-admin (Posts → Automated Blogger, with `approve=`), so
 * WordPress's own sign-in guards it, no page cache keeps it, and it works
 * wherever a security plugin moves the admin. It names the app and the
 * address it returns to, as the MCP authorization specification asks, and
 * warns when the publisher isn't one it knows or the address is this
 * computer's own.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows and answers connection requests.
 */
final class MERAF_Blogger_Consent {

	/**
	 * Hooks the answer.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_consent', [ self::class, 'handle' ] );
	}

	/**
	 * What the approval screen shows for a request, read without fetching or
	 * storing anything. Opening the screen is a link, not a choice, so an
	 * app's published document is read only when an administrator chooses
	 * Allow (handle(), after its nonce). In 2.0.2 the screen read it as it
	 * opened, so a link alone made a signed-in administrator fetch and store
	 * the document an attacker named (WordPress.org's review, 26 Nov 2026).
	 *
	 * An app whose document hasn't been read is named by its address's host,
	 * which is its publisher; one registered, or read before, by its name.
	 *
	 * @param array<string, mixed> $stored The request as authorize() kept it.
	 * @return array{problem: string}|array{name: string, publisher: string, back_to: string, verified: bool, read: bool}
	 */
	public static function view( array $stored ): array {
		$asked = $stored['asked'] ?? null;
		if ( ! is_array( $asked ) ) {
			return [ 'problem' => 'expired' ];
		}

		$found = MERAF_Blogger_OAuth::client_for( $asked, false );
		if ( isset( $found['client'] ) ) {
			return [
				'name'      => MERAF_Blogger_Clients::display_name( $found['client'] ),
				'publisher' => strtolower( (string) wp_parse_url( (string) $found['client']['client_id'], PHP_URL_HOST ) ),
				'back_to'   => (string) $found['back_to'],
				'verified'  => MERAF_Blogger_Clients::is_trusted( $found['client'] ),
				'read'      => true,
			];
		}
		if ( 'not_fetched' !== ( $found['screen'] ?? '' ) ) {
			return [ 'problem' => (string) ( $found['screen'] ?? 'expired' ) ];
		}

		$client_id = is_string( $asked['client_id'] ?? null ) ? $asked['client_id'] : '';
		$redirect  = is_string( $asked['redirect_uri'] ?? null ) ? $asked['redirect_uri'] : '';
		$host      = strtolower( (string) wp_parse_url( $client_id, PHP_URL_HOST ) );

		return [
			/* translators: %s: the host an app's description is published on, e.g. claude.ai */
			'name'      => sprintf( __( 'the app at %s', 'meraf-automated-blogger' ), $host ),
			'publisher' => $host,
			// No address asked for: the description, once read, names the one
			// it may send back to. The client_id's host isn't it (review, 27 Nov
			// 2026): '', and the screen says so in words.
			'back_to'   => $redirect,
			'verified'  => MERAF_Blogger_Clients::is_trusted_address( $client_id ),
			'read'      => false,
		];
	}

	/**
	 * Sends the person on from a request that can't go on: back to the app
	 * with the error, once its address is checked, or to the explanation.
	 *
	 * @param array<string, mixed> $outcome What MERAF_Blogger_OAuth::prepare() found.
	 */
	private static function act( array $outcome ): void {
		if ( isset( $outcome['back'] ) ) {
			self::send_back( (string) $outcome['back'] );
		}

		$why = isset( $outcome['screen'] ) ? (string) $outcome['screen'] : 'expired';
		wp_safe_redirect(
			MERAF_Blogger::screen_url(
				[
					'approve' => 'error',
					'why'     => $why,
				]
			)
		);
		exit;
	}

	/**
	 * Prints the approval screen for a request, or the problem that stopped one.
	 *
	 * @param string $approve The request's id, or 'error'.
	 */
	public static function print_screen( string $approve ): void {
		echo '<div class="wrap meraf-blogger mb-consent">';

		if ( 'error' === $approve ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which message to show; nothing is changed.
			$why = isset( $_GET['why'] ) ? sanitize_key( wp_unslash( $_GET['why'] ) ) : '';
			self::print_problem( $why );
			echo '</div>';
			return;
		}

		$stored = get_transient( 'meraf_blogger_ar_' . $approve );
		$view   = is_array( $stored ) ? self::view( $stored ) : [ 'problem' => 'expired' ];
		if ( isset( $view['problem'] ) ) {
			self::print_problem( $view['problem'] );
			echo '</div>';
			return;
		}

		$name     = $view['name'];
		$back_to  = $view['back_to'];
		$host     = (string) wp_parse_url( $back_to, PHP_URL_HOST );
		$host     = '' !== $host ? $host : (string) wp_parse_url( $back_to, PHP_URL_SCHEME ) . ':';
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$user     = wp_get_current_user();
		$verified = $view['verified'];
		?>
		<h1>
			<?php
			if ( $verified || ! $view['read'] ) {
				/* translators: 1: the app's name, or "the app at <host>", 2: the website's name */
				echo esc_html( sprintf( __( 'Allow %1$s to write for %2$s?', 'meraf-automated-blogger' ), $name, $site ) );
			} else {
				// A name an unknown app chose itself is never the heading's own
				// words: a phishing link read "Allow Claude to write…" (review,
				// 27 Nov 2026).
				/* translators: 1: the name the app gave itself, 2: where it sends the person back, e.g. example.com, 3: the website's name */
				echo esc_html( sprintf( __( 'Allow an app that calls itself “%1$s” (it sends you back to %2$s) to write for %3$s?', 'meraf-automated-blogger' ), $name, $host, $site ) );
			}
			?>
		</h1>

		<div class="mb-card">
			<?php if ( $verified ) : ?>
				<p class="mb-verified">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<?php
					/* translators: %s: the publisher's host, e.g. claude.ai */
					echo esc_html( sprintf( __( 'Verified publisher: %s', 'meraf-automated-blogger' ), $view['publisher'] ) );
					?>
				</p>
			<?php else : ?>
				<div class="mb-warning">
					<p><strong><?php esc_html_e( 'This app’s publisher isn’t one this website knows.', 'meraf-automated-blogger' ); ?></strong></p>
					<p><?php esc_html_e( 'Allow it only if you added it yourself, just now.', 'meraf-automated-blogger' ); ?></p>
				</div>
			<?php endif; ?>

			<p>
				<?php
				if ( '' === $back_to ) {
					esc_html_e( 'After you choose, you’ll go back to the address the app’s description names.', 'meraf-automated-blogger' );
				} else {
					/* translators: %s: where the person is sent after choosing, e.g. claude.ai */
					echo esc_html( sprintf( __( 'After you choose, you’ll go back to: %s', 'meraf-automated-blogger' ), $host ) );
				}
				?>
			</p>
			<?php if ( MERAF_Blogger_Clients::is_loopback( $back_to ) ) : ?>
				<div class="mb-warning">
					<p><?php esc_html_e( 'That’s a program on your own computer, such as Claude Code. Allow it only if you started this connection from it just now: any program on your computer could ask the same way.', 'meraf-automated-blogger' ); ?></p>
				</div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'It will be able to', 'meraf-automated-blogger' ); ?></h2>
			<ul class="mb-list">
				<?php // What its tools really do (review, 27 Nov 2026): any of this plugin's unpublished articles, not only its own, so the next run finishes a stopped one; and a Media Library picture's missing alt text. ?>
				<li><?php esc_html_e( 'read this plugin’s settings, the titles and addresses of your published posts and pages, this plugin’s articles that aren’t published yet, and your Media Library’s pictures when a plan takes pictures from there;', 'meraf-automated-blogger' ); ?></li>
				<li><?php esc_html_e( 'put new articles into the publishing slots you set, and change this plugin’s articles until they’re published;', 'meraf-automated-blogger' ); ?></li>
				<li><?php esc_html_e( 'describe a Media Library picture it chooses for an article, if the picture has no alt text yet.', 'meraf-automated-blogger' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'It won’t be able to', 'meraf-automated-blogger' ); ?></h2>
			<ul class="mb-list">
				<li><?php esc_html_e( 'delete anything, or publish outside your slots;', 'meraf-automated-blogger' ); ?></li>
				<li><?php esc_html_e( 'change other content, settings or users.', 'meraf-automated-blogger' ); ?></li>
			</ul>

			<p class="description">
				<?php
				/* translators: %s: the signed-in person's display name */
				echo esc_html( sprintf( __( 'You’re signed in as %s, and the connection acts with your permission. You can end it at any time under Posts → Automated Blogger → Connect Claude.', 'meraf-automated-blogger' ), $user->display_name ) );
				?>
			</p>

			<?php if ( ! $view['read'] ) : ?>
				<p>
					<?php
					/* translators: %s: the host the app's description is published on, e.g. claude.ai */
					echo esc_html( sprintf( __( 'When you choose Allow, this website reads the app’s published description from %s and checks that it may send you back to the address above. Don’t allow reads nothing.', 'meraf-automated-blogger' ), $view['publisher'] ) );
					?>
				</p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mb-actions">
				<input type="hidden" name="action" value="meraf_blogger_consent">
				<input type="hidden" name="request" value="<?php echo esc_attr( $approve ); ?>">
				<?php wp_nonce_field( 'meraf_blogger_consent_' . $approve ); ?>
				<button type="submit" name="decision" value="allow" class="button button-primary button-hero"><?php esc_html_e( 'Allow', 'meraf-automated-blogger' ); ?></button>
				<button type="submit" name="decision" value="deny" class="button button-hero"><?php esc_html_e( 'Don’t allow', 'meraf-automated-blogger' ); ?></button>
			</form>
		</div>
		<?php
		echo '</div>';
	}

	/**
	 * Answers a request, after its nonce and the capability. Allow checks it
	 * (MERAF_Blogger_OAuth::prepare(), the one moment an app's published
	 * document is fetched) and sends the app a code. Don't allow fetches
	 * nothing (refuse()).
	 */
	public static function handle(): void {
		$id = MERAF_Blogger::alnum( isset( $_POST['request'] ) ? sanitize_text_field( wp_unslash( $_POST['request'] ) ) : '' );
		check_admin_referer( 'meraf_blogger_consent_' . $id );

		if ( ! current_user_can( MERAF_Blogger::capability() ) ) {
			wp_die( esc_html__( 'Only an administrator can approve a connection.', 'meraf-automated-blogger' ), 403 );
		}

		$key    = 'meraf_blogger_ar_' . $id;
		$stored = '' !== $id ? get_transient( $key ) : false;
		// Answered once: the request is gone before anything is issued.
		delete_transient( $key );
		$asked = is_array( $stored ) ? ( $stored['asked'] ?? null ) : null;
		if ( ! is_array( $asked ) ) {
			self::act( [ 'screen' => 'expired' ] );
		}

		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		if ( 'allow' !== $decision ) {
			self::refuse( $asked );
		}

		$outcome = MERAF_Blogger_OAuth::prepare( $asked );
		if ( ! isset( $outcome['request'] ) || ! is_array( $outcome['request'] ) ) {
			self::act( $outcome );
		}
		$request = $outcome['request'];

		$args = [ 'iss' => MERAF_Blogger::issuer() ];
		if ( '' !== (string) $request['state'] ) {
			$args['state'] = (string) $request['state'];
		}

		$user_id      = get_current_user_id();
		$grant_key    = MERAF_Blogger_Tokens::create_grant( $request['client'], $user_id, (string) $request['back_to'] );
		$args['code'] = MERAF_Blogger_Tokens::issue_code( $grant_key, $request['client']['client_id'], $user_id, (string) $request['redirect_uri'], (string) $request['challenge'] );
		MERAF_Blogger_Log::add( 'connected', [ 'client' => MERAF_Blogger_Clients::display_name( $request['client'] ) ], 0, $grant_key );

		self::send_back( MERAF_Blogger_OAuth::with_query( (string) $request['back_to'], $args ) );
	}

	/**
	 * Don't allow: the app is told access_denied at its address when that
	 * address can be checked without fetching anything (an app registered
	 * here, or a document read before); otherwise the person reads that
	 * nothing was allowed, and goes back to the app themselves.
	 *
	 * @param array<string, mixed> $asked The request as authorize() kept it.
	 */
	private static function refuse( array $asked ): void {
		$found = MERAF_Blogger_OAuth::client_for( $asked, false );
		$label = isset( $found['client'] ) ? MERAF_Blogger_Clients::display_name( $found['client'] ) : strtolower( (string) wp_parse_url( is_string( $asked['client_id'] ?? null ) ? $asked['client_id'] : '', PHP_URL_HOST ) );
		MERAF_Blogger_Log::add( 'connection_refused', [ 'client' => $label ] );

		if ( ! isset( $found['back_to'] ) ) {
			self::act( [ 'screen' => 'denied' ] );
		}

		$args  = [
			'iss'               => MERAF_Blogger::issuer(),
			'error'             => 'access_denied',
			'error_description' => 'The website owner did not allow the connection.',
		];
		$state = is_string( $asked['state'] ?? null ) ? $asked['state'] : '';
		if ( '' !== $state ) {
			$args['state'] = $state;
		}

		self::send_back( MERAF_Blogger_OAuth::with_query( (string) $found['back_to'], $args ) );
	}

	/**
	 * Sends the person back to the app.
	 *
	 * @param string $url The app's redirect address with the answer added.
	 */
	private static function send_back( string $url ): void {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( 'http' === $scheme || 'https' === $scheme ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			add_filter(
				'allowed_redirect_hosts',
				static function ( $hosts ) use ( $host ) {
					return array_merge( (array) $hosts, [ $host ] );
				}
			);
			wp_safe_redirect( $url );
			exit;
		}

		// A native app's own scheme: wp_safe_redirect() sends only to http and
		// https. The address was checked against the app's registered
		// redirects when the request was made.
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- checked against the client's registered redirects at authorization.
		exit;
	}

	/**
	 * Prints why a connection can't go on, and what to do.
	 *
	 * @param string $why The problem.
	 */
	private static function print_problem( string $why ): void {
		$messages = [
			'busy'     => __( 'Too many connection requests came from your network just now. Wait ten minutes, then connect again from the app.', 'meraf-automated-blogger' ),
			'client'   => __( 'This website couldn’t identify the app that sent you here. In the app, remove the connector and add it again.', 'meraf-automated-blogger' ),
			'redirect' => __( 'The app asked to send you back to an address it never registered, so this website stopped there. In the app, remove the connector and add it again.', 'meraf-automated-blogger' ),
			'expired'     => __( 'This connection request has expired, or was already answered. Start again from the app: in Claude, Customize → Connectors, then Connect.', 'meraf-automated-blogger' ),
			'only_claude' => __( 'This website accepts connections from Claude only (Automated Blogger → Settings → Only Claude may connect), and this app isn’t Claude.', 'meraf-automated-blogger' ),
			'denied'      => __( 'You didn’t allow the connection, so the app has no access to this website. Close this page and go back to the app.', 'meraf-automated-blogger' ),
		];
		?>
		<h1><?php esc_html_e( 'This connection can’t go on', 'meraf-automated-blogger' ); ?></h1>
		<div class="mb-card">
			<p><?php echo esc_html( $messages[ $why ] ?? $messages['expired'] ); ?></p>
			<p><a class="button" href="<?php echo esc_url( MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ) ); ?>"><?php esc_html_e( 'Open the setup guide', 'meraf-automated-blogger' ); ?></a></p>
		</div>
		<?php
	}
}
