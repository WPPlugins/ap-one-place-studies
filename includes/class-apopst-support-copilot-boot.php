<?php
/**
 * AP One-Place Studies wiring for the vendored BWD Support Copilot widget.
 *
 * ALL One-Place Studies configuration for the copilot lives here: the module in
 * includes/support-copilot/ is host-agnostic and is vendored VERBATIM from its
 * canonical home (01-Plugin-Repos/70-Shared-Modules/bwd-support-copilot) - never
 * edit the vendored copy in place, and never add knowledge of this plugin to it.
 *
 * Part of both editions, required at file scope by the main plugin file. Wired to
 * the AncestorPress standard (70-Shared-Modules/bwd-support-copilot/tools/
 * ap_standard.py, 1 Oct 2026): the site's own AI answers wherever one is
 * connected in WordPress, and the support service answers only where none is.
 * The assistant sends nothing until an administrator opens it and accepts the
 * privacy notice it shows. The diagnostics are counts and versions only, and no
 * licence or edition is read or sent.
 *
 * @package AP_One_Place_Studies
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AncestorPress Support Copilot for AP One-Place Studies.
 */
class APOPST_Support_Copilot_Boot {

	/**
	 * The Support screen's slug.
	 *
	 * @var string
	 */
	const PAGE = 'apopst-support';

	/**
	 * Register this plugin's vendored copy with the newest-wins loader and schedule
	 * the config queue. Registration only - the config, which carries translated
	 * strings, is queued on `init`.
	 *
	 * @return void
	 */
	public static function register() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		require_once APOPST_PATH . 'includes/support-copilot/support-copilot.php';
		add_action( 'init', array( __CLASS__, 'init' ), 5 );
	}

	/**
	 * Queue the widget config and add the Support screen.
	 *
	 * @return void
	 */
	public static function init() {
		static $queued = false;
		if ( $queued ) {
			return;
		}
		$queued = true;

		$capability = APOPST_Admin::cap( 'menu' );

		$config = array(
			'id'                  => 'apopst',
			'slug'                => 'ap-one-place-studies',
			'version'             => APOPST_VERSION,
			// AncestorPress-branded per the estate rollout decision: the panel header
			// carries the suite name, the subtitle names the plugin.
			'display_name'        => __( 'AncestorPress Support Copilot', 'ap-one-place-studies' ),
			'endpoint_default'    => 'https://bwtlsupport.com/wp-json/bwsa/v1',
			'endpoint_option'     => 'apopst_copilot_endpoint',
			'token_option'        => 'apopst_copilot_token',
			'consent_option'      => 'apopst_copilot_consent',
			'capability'          => $capability,
			'settings_capability' => $capability,
			'capability_check'    => array( __CLASS__, 'user_can' ),
			'freemius_install_id' => array( __CLASS__, 'freemius_install_id' ),
			'activation_url'      => array( __CLASS__, 'activation_url' ),
			// The AncestorPress standard: the site's own AI answers wherever one is
			// connected in WordPress (Settings > Connectors); the support service
			// answers only where none is.
			'local_ai'            => array( __CLASS__, 'local_ai' ),
			'local_ai_available'  => array( __CLASS__, 'local_ai_available' ),
			'connectors_url'      => array( __CLASS__, 'connectors_url' ),
			'is_plugin_screen'    => array( __CLASS__, 'is_plugin_screen' ),
			// The database version this plugin's activator writes.
			'settings_keys'       => array(
				'apopst_db_version',
			),
			'diagnostics'         => array( __CLASS__, 'diagnostics' ),
			'suite'               => array( __CLASS__, 'suite_manifest' ),
			// AncestorPress verdant: One-Place Studies has no colour of its own in the palette yet, 20-AncestorPress/assets/ancestorpress-palette.css.
			'accent'              => '#2F4A3F',
			'strings'             => self::strings(),
		);

		/**
		 * Filters the Support Copilot configuration before it is queued.
		 *
		 * @param array $config Widget configuration.
		 */
		$config = (array) apply_filters( 'apopst_copilot_config', $config );

		\BlackWhiteDigital\SupportCopilot\Loader::queue( $config );

		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 20 );
		add_action( 'admin_post_apopst_save_copilot_settings', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * The booted widget instance, or null until the loader has booted.
	 *
	 * @return \BlackWhiteDigital\SupportCopilot\Copilot|null
	 */
	public static function instance() {
		return class_exists( '\BlackWhiteDigital\SupportCopilot\Loader' )
			? \BlackWhiteDigital\SupportCopilot\Loader::instance( 'apopst' )
			: null;
	}

	/**
	 * Is the given admin screen one of this plugin's? Every screen hangs off the
	 * 'apopst' menu slug, so every screen id contains it.
	 *
	 * @param  WP_Screen $screen Current screen.
	 * @return bool
	 */
	public static function is_plugin_screen( $screen ) {
		return is_object( $screen ) && false !== strpos( (string) $screen->id, 'apopst' );
	}

	/**
	 * The module's capability gate, so the module never calls current_user_can().
	 *
	 * @param  string $capability Capability the module is checking.
	 * @return bool
	 */
	public static function user_can( $capability ) {
		return current_user_can( $capability );
	}

	/**
	 * The site's Freemius install id, present once the site has opted in.
	 *
	 * @return int
	 */
	public static function freemius_install_id() {
		if ( ! function_exists( 'apopst_fs' ) ) {
			return 0;
		}
		$fs = apopst_fs();
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_registered' ) || ! $fs->is_registered() ) {
			return 0;
		}
		$site = method_exists( $fs, 'get_site' ) ? $fs->get_site() : null;
		return ( is_object( $site ) && ! empty( $site->id ) ) ? (int) $site->id : 0;
	}

	/**
	 * The Freemius opt-in address, linked from the not-yet-connected prompt.
	 *
	 * @return string
	 */
	public static function activation_url() {
		if ( ! function_exists( 'apopst_fs' ) ) {
			return '';
		}
		$fs = apopst_fs();
		return ( is_object( $fs ) && method_exists( $fs, 'get_activation_url' ) ) ? (string) $fs->get_activation_url() : '';
	}

	/**
	 * Local answering on the site's own AI: one reply from the WordPress core AI
	 * Client (Settings > Connectors), at the customer's own cost. The module
	 * supplies only this plugin's documentation and the administrator's question;
	 * nothing here reads Freemius, a token, a licence or any of this plugin's
	 * data, and it uses no AI code of this plugin's own, so it is the same in
	 * every build. The AncestorPress standard (1 Oct 2026): the customer's AI
	 * answers wherever one is connected; the support service answers only where
	 * none is.
	 *
	 * @param  string $system System prompt.
	 * @param  string $user   User prompt.
	 * @param  array  $opts   max_tokens.
	 * @return string|\WP_Error
	 */
	public static function local_ai( $system, $user, array $opts = array() ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new \WP_Error( 'apopst_copilot_unavailable', __( 'The WordPress AI Client is not available on this site.', 'ap-one-place-studies' ) );
		}
		$max_tokens = isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 1400;
		$system     = (string) $system;
		try {
			// A combined prompt is the baseline every provider honours; a separate
			// system instruction is preferred where the client supports it. The
			// builder resolves methods via __call, so it is probed by calling inside
			// try/catch - method_exists() reports false for magic methods.
			$builder = wp_ai_client_prompt( '' === $system ? $user : $system . "\n\n" . $user )->using_max_tokens( $max_tokens );
			if ( '' !== $system ) {
				try {
					$b2 = wp_ai_client_prompt( $user )->using_max_tokens( $max_tokens )->using_system_instruction( $system );
					if ( is_object( $b2 ) ) {
						$builder = $b2;
					}
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
			$text = $builder->generate_text();
			return is_wp_error( $text ) ? $text : (string) $text;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'apopst_copilot_failed', __( 'The site AI provider could not produce a reply.', 'ap-one-place-studies' ) );
		}
	}

	/**
	 * Whether the WordPress core AI Client has a provider that can generate text
	 * right now. The client ships with WordPress 7.0; on older sites this is false
	 * and the support service answers.
	 *
	 * @return bool
	 */
	public static function local_ai_available() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}
		try {
			return (bool) wp_ai_client_prompt( 'test' )->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Where an administrator connects an AI provider: Settings > Connectors from
	 * WordPress 7.0, the general Settings screen before it.
	 *
	 * @return string
	 */
	public static function connectors_url() {
		return admin_url( function_exists( 'wp_get_connectors' ) ? 'options-connectors.php' : 'options-general.php' );
	}

	/**
	 * Read-only diagnostics sent with each question the support service answers:
	 * the database version, the core library version and counts - never study data.
	 *
	 * @return array
	 */
	public static function diagnostics() {
		global $wpdb;

		$out = array(
			'db_version' => (string) get_option( APOPST_DB::DB_VERSION_OPTION, '' ),
		);

		if ( class_exists( 'APOPST_DB' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; identifier via %i; a diagnostic count.
			$out['studies_count'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', APOPST_DB::studies() ) );
		}

		if ( class_exists( 'AncestorPress\Core\Loader' ) && method_exists( 'AncestorPress\Core\Loader', 'active_version' ) ) {
			$out['ancp_core'] = (string) \AncestorPress\Core\Loader::active_version();
		}

		/**
		 * Filters the read-only diagnostics. Counts and versions only.
		 *
		 * @param array $out Diagnostic name => scalar value.
		 */
		return (array) apply_filters( 'apopst_copilot_diagnostics', $out );
	}

	/**
	 * The other active AncestorPress plugins and their versions.
	 *
	 * @return array[]
	 */
	public static function suite_manifest() {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$manifest = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $basename ) {
			$slug = dirname( (string) $basename );
			if ( '.' === $slug || 'ap-one-place-studies' === $slug ) {
				continue;
			}
			if ( 0 !== strpos( $slug, 'ap-' ) && 0 !== strpos( $slug, 'ancp-' ) ) {
				continue;
			}
			$file = WP_PLUGIN_DIR . '/' . $basename;
			if ( ! file_exists( $file ) ) {
				continue;
			}
			$data       = get_plugin_data( $file, false, false );
			$manifest[] = array(
				'slug'    => $slug,
				'version' => (string) ( $data['Version'] ?? '' ),
			);
		}
		return $manifest;
	}

	/**
	 * Add the Support screen, last in this plugin's menu.
	 *
	 * @return void
	 */
	public static function add_page() {
		add_submenu_page( 'apopst', __( 'Support', 'ap-one-place-studies' ), __( 'Support', 'ap-one-place-studies' ), APOPST_Admin::cap( 'menu' ), self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	/**
	 * Render the Support screen: the module's settings fields in this plugin's form.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( APOPST_Admin::cap( 'menu' ) ) ) {
			return;
		}
		$copilot = self::instance();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice flag set by our own redirect.
		$notice = isset( $_GET['apopst_copilot'] ) ? sanitize_key( wp_unslash( $_GET['apopst_copilot'] ) ) : '';
		echo '<div class="wrap"><h1>' . esc_html__( 'Support', 'ap-one-place-studies' ) . '</h1>';
		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Support settings saved.', 'ap-one-place-studies' ) . '</p></div>';
		} elseif ( 'error' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Support settings could not be saved. Please reload the page and try again.', 'ap-one-place-studies' ) . '</p></div>';
		}
		echo '<h2>' . esc_html__( 'Support Copilot', 'ap-one-place-studies' ) . '</h2>';
		echo '<p>' . esc_html__( 'The Support Copilot is the floating Help button on every One-Place Studies screen. It opens a popup chat that answers usage and setup questions, grounded in documentation matched to your installed version - on your own AI where one is connected in WordPress. It is read-only: it can explain, but it can never change anything. Your study data is never sent: no place, record, surname, person or source leaves your site, only the counts.', 'ap-one-place-studies' ) . '</p>';
		if ( ! $copilot ) {
			echo '<p>' . esc_html__( 'The Support Copilot module is not loaded.', 'ap-one-place-studies' ) . '</p></div>';
			return;
		}
		if ( ! $copilot->is_configured() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The assistant has no way to answer yet. Connect an AI provider in WordPress (Settings > Connectors) and it answers on your own AI, or connect this site to the AncestorPress support service through the optional Freemius opt-in for a few free answers a month. Either way, the Help button still opens with setup guidance.', 'ap-one-place-studies' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'apopst_copilot_save', 'apopst_copilot_nonce' );
		echo '<input type="hidden" name="action" value="apopst_save_copilot_settings" />';
		$copilot->render_settings_fields();
		submit_button( __( 'Save support settings', 'ap-one-place-studies' ) );
		echo '</form></div>';
	}

	/**
	 * Save the Support settings. This plugin checks its own nonce and the capability;
	 * the module's save_settings() checks its own nonce and capability again.
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( APOPST_Admin::cap( 'menu' ) ) ) {
			wp_die( esc_html__( 'You are not allowed to change support assistant settings.', 'ap-one-place-studies' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'apopst_copilot_save', 'apopst_copilot_nonce' );

		$copilot = self::instance();
		$result  = 'error';
		if ( $copilot ) {
			// Only the fields the settings form posts, each sanitised as it is read;
			// save_settings() also re-verifies its own nonce and the capability.
			$saved  = $copilot->save_settings( self::posted_settings() );
			$result = is_wp_error( $saved ) ? 'error' : 'saved';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::PAGE,
					'apopst_copilot' => $result,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * The Support settings fields from the request, each sanitised as it is read.
	 * Nothing else from the request reaches the module.
	 *
	 * @return array Field name => sanitised value.
	 */
	private static function posted_settings() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Called from handle_save() after check_admin_referer().
		$fields = array(
			'bwdsc_settings_nonce'   => isset( $_POST['bwdsc_settings_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['bwdsc_settings_nonce'] ) ) : '',
			'bwdsc_endpoint'         => isset( $_POST['bwdsc_endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['bwdsc_endpoint'] ) ) : '',
			'bwdsc_token'            => isset( $_POST['bwdsc_token'] ) ? sanitize_text_field( wp_unslash( $_POST['bwdsc_token'] ) ) : '',
			'bwdsc_token_clear'      => empty( $_POST['bwdsc_token_clear'] ) ? '' : '1',
			'bwdsc_withdraw_consent' => empty( $_POST['bwdsc_withdraw_consent'] ) ? '' : '1',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $fields;
	}

	/**
	 * Every widget text, translated here so the vendored module carries no text
	 * domain. Generated from the AncestorPress standard
	 * (70-Shared-Modules/bwd-support-copilot/tools/ap_standard.py) so the six
	 * AncestorPress plugins say the same thing: change it there, not here.
	 *
	 * @return array
	 */
	private static function strings() {
		return array(
			'launcher_label'                   => __( 'Help', 'ap-one-place-studies' ),
			'launcher_title'                   => __( 'Open the AncestorPress support assistant (answers usage and setup questions on this screen, no page change)', 'ap-one-place-studies' ),
			'panel_subtitle'                   => __( 'Instant answers about AP One-Place Studies', 'ap-one-place-studies' ),
			'consent_heading'                  => __( 'Before you start', 'ap-one-place-studies' ),
			/* translators: %host%: hostname of the support service endpoint (replaced by the widget, not by sprintf). */
			'consent_body'                     => __( 'When this site has an AI provider connected in WordPress (Settings > Connectors), the assistant tries that provider first, at your own cost: your question and chat history go to that provider, and the assistant only fetches the matching product documentation from %host%, sending your site address, the plugin and its version, the admin screen you are on and any support token or Freemius installation identifier - never your question. If that local answer fails and this site is connected to the support service, the assistant automatically falls back to the support service. When the support service answers (no AI provider is connected, or the local answer failed), it receives: your question and recent chat history; your site address and, where available, its Freemius installation identifier or support token, used to authorise the request and apply fair-use limits; the plugin version and those of the other AncestorPress plugins installed; the admin screen you are on; and a short whitelist of non-sensitive diagnostics - your database version, the core library version, and how many studies you have. Your study data is never sent: no place, record, surname, person or source leaves your site, only the counts. Passwords and API keys are never collected, and the assistant cannot change anything on your site. Ordinary questions are not kept after they are answered; only if you choose "Send to support" is the conversation retained, with the email address you give and your WordPress first and last name, so that it can become a support ticket.', 'ap-one-place-studies' ),
			'consent_accept'                   => __( 'Agree and start chatting', 'ap-one-place-studies' ),
			'consent_accept_hint'              => __( 'Records your agreement for this whole site and enables the assistant for everyone who can use it. Only a user who can manage One-Place Studies settings can accept. You can withdraw consent on the Support screen.', 'ap-one-place-studies' ),
			'greeting'                         => __( 'Hi! Ask me anything about setting up or using AP One-Place Studies - setting up your study, places, records and surnames, or importing and exporting. I answer from documentation matched to your installed version.', 'ap-one-place-studies' ),
			'input_placeholder'                => __( 'Type your question…', 'ap-one-place-studies' ),
			'send'                             => __( 'Send', 'ap-one-place-studies' ),
			'thinking'                         => __( 'Thinking…', 'ap-one-place-studies' ),
			'error_generic'                    => __( 'Sorry - the assistant could not be reached. Please try again in a moment.', 'ap-one-place-studies' ),
			'soft_gate'                        => __( 'Usage and setup questions are handled right here in the assistant. Support tickets are prioritised for bugs, billing and data issues.', 'ap-one-place-studies' ),
			'escalate_anyway'                  => __( 'Still need to raise a ticket?', 'ap-one-place-studies' ),
			'escalate_offer'                   => __( 'Not solved? You can send this conversation to the support team.', 'ap-one-place-studies' ),
			'escalate_button'                  => __( 'Send to support', 'ap-one-place-studies' ),
			'escalate_confirm_label'           => __( 'Your email for ticket replies', 'ap-one-place-studies' ),
			'escalate_confirm_hint'            => __( 'The full chat transcript, the diagnostic snapshot and your WordPress first and last name are attached to the ticket so support can see what was already tried. Your study data is not attached.', 'ap-one-place-studies' ),
			'escalate_send'                    => __( 'Create ticket', 'ap-one-place-studies' ),
			'escalate_cancel'                  => __( 'Cancel', 'ap-one-place-studies' ),
			'escalated_prefix'                 => __( 'Ticket created:', 'ap-one-place-studies' ),
			'close_title'                      => __( 'Close the assistant (your conversation is kept until you leave this page)', 'ap-one-place-studies' ),
			'new_chat'                         => __( 'New chat', 'ap-one-place-studies' ),
			'new_chat_title'                   => __( 'Clear this conversation and start again', 'ap-one-place-studies' ),
			'disabled_notice'                  => __( 'The assistant cannot answer yet: connect an AI provider in WordPress (Settings > Connectors), or connect this site to the support service.', 'ap-one-place-studies' ),
			'local_no_answer'                  => __( 'The AI provider connected to this site could not answer this from the documentation available. Rephrasing may help, and the optional AncestorPress support service - set up on the Support screen - can also answer questions and reach human support.', 'ap-one-place-studies' ),
			'escalate_needs_service'           => __( 'Sending a conversation to human support uses the support service, which is not connected on this site.', 'ap-one-place-studies' ),
			'answered_local'                   => __( 'Answered by your site AI provider', 'ap-one-place-studies' ),
			'answered_local_title'             => __( 'This reply was written by the AI provider connected to this site, at your own cost, using product documentation fetched from the support service.', 'ap-one-place-studies' ),
			/* translators: %d: number of free hub-answered questions remaining this month (replaced by the widget, not by sprintf). */
			'allowance_left'                   => __( '%d free assistant answer(s) left this month on this site.', 'ap-one-place-studies' ),
			'consent_denied'                   => __( 'Only a user who can manage One-Place Studies settings can enable the assistant for this site.', 'ap-one-place-studies' ),
			'settings_error_cap'               => __( 'You are not allowed to change support assistant settings.', 'ap-one-place-studies' ),
			'settings_error_nonce'             => __( 'Security check failed - please reload the page and try again.', 'ap-one-place-studies' ),
			'settings_error_https'             => __( 'The support endpoint must be an https:// URL.', 'ap-one-place-studies' ),
			'settings_token_label'             => __( 'Support token', 'ap-one-place-studies' ),
			'settings_token_ph_set'            => __( '•••••••• (a token is set - leave blank to keep it)', 'ap-one-place-studies' ),
			'settings_token_ph_unset'          => __( 'Paste the support token AncestorPress gave you', 'ap-one-place-studies' ),
			/* translators: %state%: "enabled" or "disabled" (replaced by the widget, not by sprintf). */
			'settings_token_desc'              => __( 'Authorises this site with the AncestorPress support service, which answers when this site has no AI provider of its own and handles tickets. The service stays %state% until a valid token is entered or the site is connected through the Freemius opt-in. The token is stored in this site\'s database and sent only to the support endpoint below - never to the browser.', 'ap-one-place-studies' ),
			'settings_state_enabled'           => __( 'enabled', 'ap-one-place-studies' ),
			'settings_state_disabled'          => __( 'disabled', 'ap-one-place-studies' ),
			'settings_token_clear_label'       => __( 'Clear the stored token (turns off token-based access).', 'ap-one-place-studies' ),
			'settings_endpoint_label'          => __( 'Support endpoint', 'ap-one-place-studies' ),
			'settings_endpoint_desc'           => __( 'Base URL of the support service the assistant talks to (must be https://). Leave blank to use the default shown below. Only change this if AncestorPress tells you to.', 'ap-one-place-studies' ),
			'settings_mode_label'              => __( 'Answer mode', 'ap-one-place-studies' ),
			'settings_mode_local_title'        => __( 'This site\'s own AI (detected)', 'ap-one-place-studies' ),
			'settings_mode_local_desc'         => __( 'Questions are answered by the AI provider connected to this site, at your own cost. The support service is asked only for the matching documentation (never your question). If your AI cannot answer and this site is connected to the support service, the assistant automatically falls back to it, and your question and recent chat history are then sent to the service. Replies answered by your AI are labelled in the chat.', 'ap-one-place-studies' ),
			'settings_mode_hub_title'          => __( 'Support service', 'ap-one-place-studies' ),
			'settings_mode_hub_desc'           => __( 'Questions are answered by the AncestorPress support service, using documentation matched to your installed version - a few free answers a month. Connect an AI provider in WordPress (Settings > Connectors) and your own AI answers instead, as often as you like.', 'ap-one-place-studies' ),
			'settings_consent_label'           => __( 'Privacy consent', 'ap-one-place-studies' ),
			/* translators: %date%: the date consent was accepted, Y-m-d (replaced by the widget, not by sprintf). */
			'settings_consent_accepted'        => __( 'Accepted on this site on %date%.', 'ap-one-place-studies' ),
			'settings_consent_accepted_nodate' => __( 'Accepted on this site.', 'ap-one-place-studies' ),
			'settings_consent_withdraw'        => __( 'Withdraw consent. The assistant will show the privacy notice again before the next chat; nothing is sent until someone re-accepts.', 'ap-one-place-studies' ),
			'settings_consent_pending'         => __( 'Not yet accepted. Before the first chat, the assistant shows a notice explaining exactly what is sent (your question plus a read-only snapshot of counts and versions, never your study data); a user who can manage One-Place Studies settings must agree before anything is sent.', 'ap-one-place-studies' ),
			'onboard_heading'                  => __( 'Get instant answers about AP One-Place Studies', 'ap-one-place-studies' ),
			'onboard_activate_body'            => __( 'No AI provider is connected to this site yet. You can connect it to the AncestorPress support service for a few free answers a month: it registers the site through the optional Freemius opt-in, needs no payment, and you can disconnect at any time.', 'ap-one-place-studies' ),
			'onboard_activate_cta'             => __( 'Connect for free answers', 'ap-one-place-studies' ),
			'onboard_byok_body'                => __( 'Or answer on your own AI: connect an AI provider in WordPress (Settings > Connectors) and the assistant answers on it, as often as you like, using documentation fetched from the support service.', 'ap-one-place-studies' ),
			'onboard_byok_cta'                 => __( 'Connect your own AI provider', 'ap-one-place-studies' ),
			'byok_hint'                        => __( 'Connect your own AI provider in WordPress for unlimited answers at your own cost.', 'ap-one-place-studies' ),
		);
	}
}
