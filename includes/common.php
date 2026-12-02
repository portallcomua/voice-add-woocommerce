<?php
/**
 * Спільне ядро Voice ADD (Voice ADD for WooCommerce PRO).
 * Мова, роль, права, інтеграція з Pay Box, оновлення з GitHub, налаштування,
 * головна сторінка, інструкції, збереження.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ====================================================================== */
/* 1. МОВА                                                                 */
/* ====================================================================== */
function vawc_lang() {
	$o = get_option( 'vawc_lang', 'auto' );
	if ( 'uk' === $o || 'en' === $o ) {
		return $o;
	}
	$loc = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
	return ( 0 === strpos( $loc, 'en' ) ) ? 'en' : 'uk';
}
function vawc_en() { return 'en' === vawc_lang(); }
function vawc_t( $ua, $en ) { return vawc_en() ? $en : $ua; }

function vawc_norm( $s ) {
	$s = mb_strtolower( (string) $s, 'UTF-8' );
	$s = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $s );
	return trim( $s );
}

/* ====================================================================== */
/* 2. АВТООНОВЛЕННЯ З GITHUB                                               */
/* ====================================================================== */
class VAWC_Updater {
	private $basename, $slug, $repo, $version;

	public function __construct( $file, $repo, $version ) {
		$this->basename = plugin_basename( $file );
		$this->slug     = dirname( $this->basename );
		$this->repo     = $repo;
		$this->version  = $version;
		add_filter( 'update_plugins_github.com', array( $this, 'update_uri' ), 10, 4 );
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check' ) );
		add_filter( 'plugins_api', array( $this, 'info' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_dir' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrade' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'maybe_manual_check' ) );
	}

	private function key() { return 'vawc_gh_' . md5( $this->repo ); }

	private $last_error = '';

	public function last_error() { return $this->last_error; }

	public function flush() {
		delete_transient( $this->key() );
		$this->last_error = '';
	}

	public function remote() {
		$this->last_error = '';
		$cached = get_transient( $this->key() );
		if ( false !== $cached ) {
			return $cached ? $cached : null;
		}

		$api_error = '';
		$api = wp_remote_get(
			'https://api.github.com/repos/' . $this->repo . '/releases/latest',
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'headers'     => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Voice-ADD-WordPress-Updater',
				),
			)
		);

		if ( is_wp_error( $api ) ) {
			$api_error = $api->get_error_message();
		} else {
			$api_code = (int) wp_remote_retrieve_response_code( $api );
			$api_data = 200 === $api_code ? json_decode( wp_remote_retrieve_body( $api ) ) : null;
			if ( $api_data && ! empty( $api_data->tag_name ) ) {
				$zip = ! empty( $api_data->zipball_url ) ? $api_data->zipball_url : '';
				if ( ! empty( $api_data->assets ) ) {
					foreach ( $api_data->assets as $asset ) {
						if ( isset( $asset->name, $asset->browser_download_url ) && preg_match( '/\\.zip$/i', $asset->name ) ) {
							$zip = $asset->browser_download_url;
							if ( $asset->name === $this->slug . '.zip' ) {
								break;
							}
						}
					}
				}
				if ( $zip ) {
					$out = (object) array(
						'version' => ltrim( $api_data->tag_name, 'vV' ),
						'zip'     => esc_url_raw( $zip ),
						'url'     => ! empty( $api_data->html_url ) ? esc_url_raw( $api_data->html_url ) : '',
					);
					set_transient( $this->key(), $out, 10 * MINUTE_IN_SECONDS );
					return $out;
				}
				$api_error = 'GitHub API не повернув ZIP-архів релізу.';
			} else {
				$api_json = json_decode( wp_remote_retrieve_body( $api ) );
				$api_error = ( $api_json && ! empty( $api_json->message ) )
					? 'GitHub API HTTP ' . $api_code . ': ' . sanitize_text_field( $api_json->message )
					: 'GitHub API HTTP ' . $api_code;
			}
		}

		/*
		 * Резервний спосіб не використовує GitHub REST API.
		 * Він потрібен, коли спільний IP хостингу вичерпав ліміт запитів api.github.com.
		 */
		$page = wp_remote_get(
			'https://github.com/' . $this->repo . '/releases/latest',
			array(
				'timeout'     => 20,
				'redirection' => 5,
				'headers'     => array(
					'Accept'     => 'text/html',
					'User-Agent' => 'Mozilla/5.0 (compatible; Voice-ADD-WordPress-Updater/1.0)',
				),
			)
		);
		if ( is_wp_error( $page ) ) {
			$this->last_error = trim( $api_error . '; GitHub releases page: ' . $page->get_error_message(), '; ' );
			return null;
		}
		$page_code = (int) wp_remote_retrieve_response_code( $page );
		$page_body = wp_remote_retrieve_body( $page );
		if ( 200 !== $page_code || ! is_string( $page_body ) || '' === $page_body ) {
			$this->last_error = trim( $api_error . '; GitHub releases page HTTP ' . $page_code, '; ' );
			return null;
		}

		$repo_path = preg_quote( $this->repo, '~' );
		if ( ! preg_match( '~/' . $repo_path . '/releases/tag/([^"?#/<>]+)~i', $page_body, $match ) ) {
			$this->last_error = trim( $api_error . '; Не вдалося визначити тег останнього релізу на сторінці GitHub.', '; ' );
			return null;
		}
		$tag = rawurldecode( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ) );
		$version = ltrim( $tag, 'vV' );
		if ( ! preg_match( '/^\\d+\\.\\d+\\.\\d+$/', $version ) ) {
			$this->last_error = 'GitHub повернув некоректний тег релізу: ' . sanitize_text_field( $tag );
			return null;
		}

		$out = (object) array(
			'version' => $version,
			'zip'     => esc_url_raw( 'https://github.com/' . $this->repo . '/archive/refs/tags/' . rawurlencode( $tag ) . '.zip' ),
			'url'     => esc_url_raw( 'https://github.com/' . $this->repo . '/releases/tag/' . rawurlencode( $tag ) ),
		);
		set_transient( $this->key(), $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	public function check( $t ) {
		if ( ! is_object( $t ) ) {
			return $t;
		}
		if ( ! isset( $t->response ) || ! is_array( $t->response ) ) {
			$t->response = array();
		}
		if ( ! isset( $t->no_update ) || ! is_array( $t->no_update ) ) {
			$t->no_update = array();
		}
		$r = $this->remote();
		if ( $r && ! empty( $r->zip ) && version_compare( $this->version, $r->version, '<' ) ) {
			$t->response[ $this->basename ] = (object) array(
				'slug'        => $this->slug,
				'plugin'      => $this->basename,
				'new_version' => $r->version,
				'package'     => $r->zip,
				'url'         => $r->url,
			);
			unset( $t->no_update[ $this->basename ] );
		}
		return $t;
	}

	public function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || $args->slug !== $this->slug ) {
			return $res;
		}
		$r = $this->remote();
		if ( ! $r ) {
			return $res;
		}
		return (object) array(
			'name'          => 'Voice ADD for WooCommerce PRO',
			'slug'          => $this->slug,
			'version'       => $r->version,
			'download_link' => $r->zip,
			'requires_php'  => '7.4',
			'sections'      => array(
				'description' => 'Голосове додавання товарів у WooCommerce з фото, прибиранням фону, атрибутами та варіаціями.',
			),
		);
	}

	public function update_uri( $update, $plugin_data, $plugin_file, $locales ) {
		if ( $plugin_file !== $this->basename ) {
			return $update;
		}
		$r = $this->remote();
		if ( ! $r || empty( $r->zip ) || ! version_compare( $this->version, $r->version, '<' ) ) {
			return false;
		}
		return array(
			'slug'    => $this->slug,
			'version' => $r->version,
			'url'     => $r->url,
			'package' => $r->zip,
		);
	}

	public function on_upgrade( $upgrader, $options ) {
		if ( ! empty( $options['action'] ) && 'update' === $options['action'] && ( ! isset( $options['type'] ) || 'plugin' === $options['type'] ) ) {
			$this->flush();
			delete_site_transient( 'update_plugins' );
		}
	}

	public function row_meta( $links, $file ) {
		if ( $file === $this->basename && current_user_can( 'update_plugins' ) ) {
			$url = wp_nonce_url( admin_url( 'plugins.php?vawc_check_update=1' ), 'vawc_check_update_row' );
			$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html( vawc_t( 'Перевірити оновлення', 'Check for updates' ) ) . '</a>';
		}
		return $links;
	}

	public function maybe_manual_check() {
		if ( empty( $_GET['vawc_check_update'] ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'vawc_check_update_row' ) ) {
			return;
		}
		$this->flush();
		delete_site_transient( 'update_plugins' );
		if ( function_exists( 'wp_clean_plugins_cache' ) ) {
			wp_clean_plugins_cache( true );
		}
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php?vawc_checked=1' ) );
		exit;
	}

	public function fix_dir( $source, $remote_source, $upgrader, $hook_extra ) {
		$is_ours = ! empty( $hook_extra['plugin'] ) && $hook_extra['plugin'] === $this->basename;
		if ( ! $is_ours && ! file_exists( trailingslashit( $source ) . 'voice-add-woocommerce.php' ) ) {
			return $source;
		}
		global $wp_filesystem;
		$new = trailingslashit( $remote_source ) . $this->slug . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $new ) ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $new, true ) ) {
			return $new;
		}
		return $source;
	}

}

function vawc_updater() {
	static $u = null;
	if ( null === $u ) {
		$u = new VAWC_Updater( VAWC_FILE, VAWC_GITHUB, VAWC_VERSION );
	}
	return $u;
}
vawc_updater();

/* ====================================================================== */
/* 3. PRO ЧЕРЕЗ FREEMIUS                                                   */
/* ====================================================================== */
function vawc_paybox_url() { return untrailingslashit( VAWC_HUB ); }

/** Отримує дані про сервіс та ціну з UA Pay Box (тільки через публічний REST API, кеш 6 год). */
function vawc_service_info( $force = false ) {
	$locale = vawc_en() ? 'en' : 'uk';
	$key    = 'vawc_service_info_' . $locale;
	if ( ! $force ) {
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
	}
	$url = add_query_arg( array(
		'service' => 'voice-add-woocommerce',
		'locale'  => $locale,
		'email'   => sanitize_email( get_option( 'admin_email' ) ),
	), vawc_paybox_url() . '/wp-json/upb/v1/service' );
	$res = wp_remote_get( $url, array( 'timeout' => 8, 'redirection' => 2, 'headers' => array( 'Accept' => 'application/json' ) ) );
	if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $data ) ) {
			set_transient( $key, $data, 6 * HOUR_IN_SECONDS );
			return $data;
		}
	}
	set_transient( $key, array(), 30 * MINUTE_IN_SECONDS );
	return array();
}

/** Пряме посилання на Freemius Checkout (бере з UA Pay Box або резервний план 81250). */
function vawc_checkout_url() {
	$info = vawc_service_info();
	$url  = ! empty( $info['checkout_url'] ) ? $info['checkout_url'] : ( ! empty( $info['url'] ) ? $info['url'] : 'https://checkout.freemius.com/product/46141/plan/81250/' );
	return esc_url_raw( add_query_arg( array(
		'user_email'    => sanitize_email( get_option( 'admin_email' ) ),
		'readonly_user' => 'true',
		'cancel_url'    => admin_url( 'admin.php?page=vawc_main' ),
	), $url ) );
}

/**
 * Ціна PRO: спочатку з публічного REST Pay Box, або резерв — 33 USD / курс НБУ.
 */
function vawc_pro_price() {
	$info = vawc_service_info();
	if ( ! empty( $info['price'] ) && is_string( $info['price'] ) ) {
		return sanitize_text_field( $info['price'] );
	}
	if ( vawc_en() ) {
		return '$33';
	}

	$rate = get_transient( 'vawc_freemius_usd_nbu_rate' );
	if ( false === $rate || ! is_numeric( $rate ) || (float) $rate <= 0 ) {
		$response = wp_remote_get(
			'https://bank.gov.ua/NBUStatService/v1/statdirectory/exchange?valcode=USD&json',
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $data ) && ! empty( $data[0]['rate'] ) && is_numeric( $data[0]['rate'] ) ) {
				$rate = (float) $data[0]['rate'];
				set_transient( 'vawc_freemius_usd_nbu_rate', $rate, 12 * HOUR_IN_SECONDS );
			}
		}
	}

	if ( is_numeric( $rate ) && (float) $rate > 0 ) {
		return number_format_i18n( (int) round( 33 * (float) $rate ), 0 ) . ' грн';
	}

	// Не підміняємо ціну старим значенням з UA Pay Box, якщо НБУ тимчасово недоступний.
	return '33 USD';
}

/** Перевірка покупки через email у центральному Pay Box; ключ вводити не потрібно. */

/** Нормалізований домен поточного WordPress-сайту для UA Pay Box. */
function vawc_site_domain() {
	$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$host = strtolower( preg_replace( '/^www\\./i', '', (string) $host ) );
	return sanitize_text_field( $host );
}

/** Перевірка PRO через UA Pay Box: email, домен, whitelist та підтверджені платежі. */
function vawc_pro_state( $force = false ) {
	$email  = sanitize_email( get_option( 'admin_email' ) );
	$domain = vawc_site_domain();
	$cache  = get_option( 'vawc_freemius_pro', array() );
	$cache  = is_array( $cache ) ? $cache : array();
	$checked = isset( $cache['checked'] ) ? (int) $cache['checked'] : 0;
	$same_email = isset( $cache['email'] ) && strtolower( (string) $cache['email'] ) === strtolower( (string) $email );
	$same_domain = isset( $cache['domain'] ) && strtolower( (string) $cache['domain'] ) === strtolower( (string) $domain );
	$verified_live = $same_email && $same_domain && ! empty( $cache['verified_live'] );
	$valid_cached = $verified_live && isset( $cache['state'] ) && in_array( $cache['state'], array( 'active', 'unlimited' ), true );

	if ( ! $force && $verified_live && $checked && ( time() - $checked ) < 5 * MINUTE_IN_SECONDS ) {
		return $cache;
	}
	if ( ( ! $email || ! is_email( $email ) ) && '' === $domain ) {
		return array( 'state' => 'free', 'expires' => 0, 'checked' => time(), 'email' => $email, 'domain' => $domain, 'verified_live' => false );
	}

	$body = array( 'service' => 'voice-add-woocommerce', 'domain' => $domain );
	if ( $email && is_email( $email ) ) {
		$body['email'] = $email;
	}
	$response = wp_remote_post( vawc_hub_url() . '/wp-json/upb/v1/license/status', array(
		'timeout'     => 12,
		'redirection' => 2,
		'headers'     => array( 'Accept' => 'application/json' ),
		'body'        => $body,
	) );

	if ( is_wp_error( $response ) ) {
		return $valid_cached && $checked && ( time() - $checked ) <= 7 * DAY_IN_SECONDS
			? $cache
			: array( 'state' => 'free', 'expires' => 0, 'checked' => $checked, 'email' => $email, 'domain' => $domain, 'verified_live' => false );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== $code || ! is_array( $data ) || ! array_key_exists( 'valid', $data ) || ! array_key_exists( 'environment', $data ) ) {
		return $valid_cached && $checked && ( time() - $checked ) <= 7 * DAY_IN_SECONDS
			? $cache
			: array( 'state' => 'free', 'expires' => 0, 'checked' => $checked, 'email' => $email, 'domain' => $domain, 'verified_live' => false );
	}

	$environment = isset( $data['environment'] ) ? strtolower( trim( (string) $data['environment'] ) ) : '';
	$is_live = in_array( $environment, array( 'production', 'live', 'whitelist', 'privat_konvert', 'manual', 'gift', '0' ), true )
		|| ( isset( $data['environment'] ) && 0 === $data['environment'] );
	$valid   = in_array( $data['valid'], array( true, 1, '1', 'true', 'yes' ), true );
	$active  = $valid && $is_live;
	$expires = isset( $data['expires'] ) ? absint( $data['expires'] ) : 0;
	$state   = array(
		'state'         => $active ? ( $expires ? 'active' : 'unlimited' ) : 'free',
		'expires'       => $active ? $expires : 0,
		'checked'       => time(),
		'email'         => $email,
		'domain'        => $domain,
		'status'        => isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'unknown',
		'environment'   => $active ? $environment : 'sandbox_or_unverified',
		'method'        => isset( $data['method'] ) ? sanitize_key( $data['method'] ) : '',
		'verified_live' => true,
	);
	update_option( 'vawc_freemius_pro', $state, false );
	return $state;
}

/** Створення заявки на оплату через Приват Конверт у центральному UA Pay Box. */
function vawc_ajax_privat_request() {
	check_ajax_referer( 'vawc_privat_request', 'nonce' );
	if ( ! current_user_can( 'vawc_use' ) ) {
		wp_send_json_error( array( 'message' => vawc_t( 'Доступ заборонено.', 'Access denied.' ) ), 403 );
	}

	$info = vawc_service_info( true );
	if ( empty( $info['privat_enabled'] ) ) {
		wp_send_json_error( array( 'message' => vawc_t( 'Приват Конверт не налаштований або вимкнений для цієї послуги в UA Pay Box.', 'Privat Konvert is not configured or enabled for this service in UA Pay Box.' ) ), 400 );
	}

	$identity_mode = ( isset( $info['privat_identity'] ) && 'domain' === $info['privat_identity'] ) ? 'domain' : 'email';
	$email = sanitize_email( get_option( 'admin_email' ) );
	if ( 'domain' === $identity_mode ) {
		$identity = vawc_site_domain();
	} else {
		$identity = isset( $_POST['identity'] ) ? sanitize_email( wp_unslash( $_POST['identity'] ) ) : '';
		if ( ! is_email( $identity ) ) {
			wp_send_json_error( array( 'message' => vawc_t( 'Вкажіть коректний email покупця.', 'Enter a valid purchaser email.' ) ), 400 );
		}
		$email = $identity;
	}

	$crimea = isset( $_POST['crimea'] ) ? sanitize_text_field( wp_unslash( $_POST['crimea'] ) ) : '';
	if ( ! empty( $info['privat_block_russian'] ) && 'ukrainian' !== $crimea ) {
		wp_send_json_error( array( 'message' => vawc_t( 'Для продовження оберіть правильну відповідь на запитання «Чий Крим?».', 'Choose the correct answer to “Whose is Crimea?” to continue.' ) ), 400 );
	}

	$response = wp_remote_post( vawc_hub_url() . '/wp-json/upb/v1/privat/request', array(
		'timeout'     => 20,
		'redirection' => 2,
		'headers'     => array( 'Accept' => 'application/json' ),
		'body'        => array(
			'service'  => 'voice-add-woocommerce',
			'email'    => $email,
			'identity' => $identity,
			'crimea'   => $crimea,
		),
	) );
	if ( is_wp_error( $response ) ) {
		wp_send_json_error( array( 'message' => $response->get_error_message() ), 502 );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || $code < 200 || $code >= 300 || empty( $data['ok'] ) ) {
		$message = is_array( $data ) && ! empty( $data['message'] )
			? sanitize_text_field( $data['message'] )
			: vawc_t( 'Не вдалося створити заявку. Перевірте налаштування UA Pay Box.', 'Could not create the request. Check UA Pay Box settings.' );
		wp_send_json_error( array( 'message' => $message, 'audio_url' => ! empty( $data['audio_url'] ) ? esc_url_raw( $data['audio_url'] ) : '' ), $code >= 400 && $code < 600 ? $code : 502 );
	}

	wp_send_json_success( array(
		'payment_url' => ! empty( $data['payment_url'] ) ? esc_url_raw( $data['payment_url'] ) : '',
		'payee'       => isset( $data['payee'] ) ? sanitize_text_field( $data['payee'] ) : '',
		'details'     => isset( $data['details'] ) ? sanitize_text_field( $data['details'] ) : '',
		'comment'     => isset( $data['comment'] ) ? sanitize_text_field( $data['comment'] ) : '',
		'notice'      => isset( $data['notice'] ) ? sanitize_text_field( $data['notice'] ) : '',
		'term_label'  => isset( $data['term_label'] ) ? sanitize_text_field( $data['term_label'] ) : '',
	) );
}
add_action( 'wp_ajax_vawc_privat_request', 'vawc_ajax_privat_request' );

function vawc_is_pro() {
	$c = vawc_pro_state();
	return isset( $c['state'] ) && in_array( $c['state'], array( 'active', 'unlimited' ), true ) && ( empty( $c['expires'] ) || (int) $c['expires'] > time() );
}
function vawc_buy_button( $label = '' ) {
	$url = vawc_checkout_url();
	if ( ! $url ) return '<span class="button va-buy-disabled">' . esc_html( vawc_t( 'Оплата тимчасово недоступна', 'Checkout temporarily unavailable' ) ) . '</span>';
	return '<a class="button button-primary va-buy" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ? $label : vawc_t( 'Придбати PRO', 'Buy PRO' ) ) . '</a>';
}

/* Безкоштовний ліміт — 25 успішно створених товарів на користувача. */
function vawc_limit() { return (int) apply_filters( 'vawc_free_limit', VAWC_FREE_LIMIT ); }
function vawc_count() { return (int) get_user_meta( get_current_user_id(), 'vawc_ops', true ); }
function vawc_inc( $n = 1 ) { update_user_meta( get_current_user_id(), 'vawc_ops', vawc_count() + (int) $n ); }
function vawc_remaining() { return max( 0, vawc_limit() - vawc_count() ); }
function vawc_can_create( $n = 1 ) { return vawc_is_pro() || vawc_count() + (int) $n <= vawc_limit(); }

/* ====================================================================== */
/* 4. РОЛЬ, ПРАВА, АКТИВАЦІЯ                                               */
/* ====================================================================== */
function vawc_setup() {
	$role = get_role( 'vawc_manager' );
	if ( ! $role ) {
		add_role( 'vawc_manager', 'Менеджер плагіна voice-add-woocommerce', vawc_role_caps() );
	} else {
		foreach ( vawc_role_caps() as $cap => $grant ) {
			if ( $grant && ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
	}
	add_option( 'vawc_draft', '1' );
	add_option( 'vawc_rbg_api', '' );
	add_option( 'vawc_lang', 'auto' );
	add_option( 'vawc_allowed_roles', array( 'administrator', 'vawc_manager' ) );
	update_option( 'vawc_ver', VAWC_VERSION );
}
add_action( 'admin_init', function () {
	if ( get_option( 'vawc_ver' ) !== VAWC_VERSION ) {
		vawc_setup();
	}
} );

/** Віртуальне право vawc_use: адміністратори + вибрані в налаштуваннях ролі. */
add_filter( 'user_has_cap', function ( $allcaps, $caps, $args, $user ) {
	if ( in_array( 'vawc_use', (array) $caps, true ) ) {
		$allowed = (array) get_option( 'vawc_allowed_roles', array( 'administrator', 'vawc_manager' ) );
		if ( ! empty( $allcaps['manage_options'] ) || array_intersect( (array) $user->roles, $allowed ) ) {
			$allcaps['vawc_use'] = true;
		}
	}
	return $allcaps;
}, 10, 4 );

/* ====================================================================== */
/* 5. ПОЛЯ (маяки)                                                         */
/* ====================================================================== */
function vawc_fields() {
	static $f = null;
	if ( null === $f ) {
		$f = array_merge( vawc_base_fields(), vawc_dynamic_fields() );
	}
	return $f;
}
function vawc_label( $def ) { return vawc_en() ? $def['en'] : $def['ua']; }

function vawc_field_map() {
	static $m = null;
	if ( null === $m ) {
		$m = array();
		foreach ( vawc_fields() as $d ) {
			$names = array_merge( array( $d['ua'], $d['en'] ), isset( $d['aliases'] ) ? $d['aliases'] : array() );
			foreach ( $names as $n ) {
				$k = vawc_norm( $n );
				if ( '' !== $k && ! isset( $m[ $k ] ) ) {
					$m[ $k ] = $d['key'];
				}
			}
		}
	}
	return $m;
}
function vawc_field_def( $key ) {
	foreach ( vawc_fields() as $d ) {
		if ( $d['key'] === $key ) {
			return $d;
		}
	}
	return null;
}

function vawc_template() {
	$out = '';
	foreach ( vawc_fields() as $d ) {
		if ( ! empty( $d['tpl'] ) ) {
			$out .= vawc_label( $d ) . ": \n";
		}
	}
	return $out;
}

/** Розбір тексту форми: «Маяк: значення» → масив. */
function vawc_parse_text( $raw ) {
	$map  = vawc_field_map();
	$data = array();
	$rep  = array();
	$cust = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
		$line = trim( $line );
		$pos  = strpos( $line, ':' );
		if ( '' === $line || false === $pos ) {
			continue;
		}
		$label = trim( substr( $line, 0, $pos ) );
		$val   = trim( substr( $line, $pos + 1 ) );
		if ( '' === $val ) {
			continue;
		}
		$n = vawc_norm( $label );
		if ( isset( $map[ $n ] ) ) {
			$def = vawc_field_def( $map[ $n ] );
			if ( $def && 'attr' === $def['kind'] ) {
				continue; // рядок-маяк «Атрибут:» без назви — пропускаємо
			}
			if ( $def && 'repeat' === $def['kind'] ) {
				$rep[ $def['key'] ][] = $val;
			} else {
				$data[ $map[ $n ] ] = $val;
			}
		} elseif ( preg_match( '/^(атрибут|attribute)\s+(.+)$/u', $n ) ) {
			$cname          = trim( preg_replace( '/^(атрибут|attribute)\s+/iu', '', $label ) );
			$cust[ $cname ] = isset( $cust[ $cname ] ) ? $cust[ $cname ] . ', ' . $val : $val;
		}
	}
	return array( 'data' => $data, 'rep' => $rep, 'custom' => $cust );
}

/** Назва атрибута зі слів диктовки → ключ 'attr:slug' існуючого атрибута (або ''). */
function vawc_resolve_attr( $name ) {
	$n = vawc_norm( $name );
	foreach ( vawc_attr_defs() as $a ) {
		if ( $n === vawc_norm( $a['label'] ) || $n === vawc_norm( $a['slug'] ) ) {
			return $a['key'];
		}
	}
	return '';
}

function vawc_num( $s ) {
	$s = str_replace( array( ' ', "\xC2\xA0" ), '', (string) $s );
	$s = str_replace( ',', '.', $s );
	if ( preg_match( '/-?\d+(?:\.\d+)?/', $s, $m ) ) {
		return $m[0];
	}
	return '';
}

function vawc_term_ids( $names, $taxonomy ) {
	$ids = array();
	foreach ( (array) $names as $name ) {
		$name = trim( $name );
		if ( '' === $name ) {
			continue;
		}
		$t = term_exists( $name, $taxonomy );
		if ( ! $t ) {
			$t = wp_insert_term( $name, $taxonomy );
		}
		if ( is_wp_error( $t ) ) {
			continue;
		}
		$ids[] = (int) ( is_array( $t ) ? $t['term_id'] : $t );
	}
	return $ids;
}

/** Ієрархія «Батько > Дитина»: повертає ID останнього терму. */
function vawc_term_path( $path, $taxonomy ) {
	$parent = 0;
	$last   = 0;
	foreach ( array_filter( array_map( 'trim', explode( '>', $path ) ) ) as $name ) {
		$t = term_exists( $name, $taxonomy, $parent );
		if ( ! $t ) {
			$t = wp_insert_term( $name, $taxonomy, array( 'parent' => $parent ) );
		}
		if ( is_wp_error( $t ) ) {
			break;
		}
		$last   = (int) ( is_array( $t ) ? $t['term_id'] : $t );
		$parent = $last;
	}
	return $last;
}

/* ====================================================================== */
/* 6. ЗОБРАЖЕННЯ                                                           */
/* ====================================================================== */
function vawc_save_images( $pid, $imgs ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$ids = array();
	$map = array(
		IMAGETYPE_JPEG => array( 'jpg', 'image/jpeg' ),
		IMAGETYPE_PNG  => array( 'png', 'image/png' ),
		IMAGETYPE_WEBP => array( 'webp', 'image/webp' ),
	);
	foreach ( array_slice( (array) $imgs, 0, 10 ) as $i => $b64 ) {
		if ( ! is_string( $b64 ) || false === ( $p = strpos( $b64, 'base64,' ) ) ) {
			continue;
		}
		$bin = base64_decode( substr( $b64, $p + 7 ), true );
		if ( ! $bin ) {
			continue;
		}
		$info = @getimagesizefromstring( $bin );
		if ( ! $info || ! isset( $map[ $info[2] ] ) ) {
			continue;
		}
		$up = wp_upload_bits( 'vawc_' . (int) $pid . '_' . time() . '_' . (int) $i . '.' . $map[ $info[2] ][0], null, $bin );
		if ( ! empty( $up['error'] ) ) {
			continue;
		}
		$aid = wp_insert_attachment(
			array( 'post_mime_type' => $map[ $info[2] ][1], 'post_title' => get_the_title( $pid ) ? get_the_title( $pid ) : 'image', 'post_status' => 'inherit' ),
			$up['file'],
			$pid
		);
		if ( ! $aid || is_wp_error( $aid ) ) {
			continue;
		}
		wp_update_attachment_metadata( $aid, wp_generate_attachment_metadata( $aid, $up['file'] ) );
		$ids[] = (int) $aid;
	}
	return $ids;
}

function vawc_sideload_images( $pid, $urls ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$ids = array();
	foreach ( array_slice( (array) $urls, 0, 10 ) as $url ) {
		$url = esc_url_raw( trim( $url ) );
		if ( ! $url ) {
			continue;
		}
		$id = media_sideload_image( $url, $pid, null, 'id' );
		if ( ! is_wp_error( $id ) ) {
			$ids[] = (int) $id;
		}
	}
	return $ids;
}

/* ====================================================================== */
/* 7. МЕНЮ                                                                 */
/* ====================================================================== */
add_action( 'admin_menu', function () {
	add_menu_page( 'Voice ADD for WooCommerce PRO', 'Voice ADD WC', 'vawc_use', 'vawc_main', 'vawc_page_main', 'dashicons-microphone', 30 );
	add_submenu_page( 'vawc_main', vawc_t( 'Додавання голосом', 'Voice add' ), '🎤 ' . vawc_t( 'Додавання голосом', 'Voice add' ), 'vawc_use', 'vawc_main', 'vawc_page_main' );
	add_submenu_page( 'vawc_main', vawc_t( 'Налаштування', 'Settings' ), '⚙️ ' . vawc_t( 'Налаштування', 'Settings' ), 'manage_options', 'vawc_settings', 'vawc_page_settings' );
}, 20 );

add_filter( 'plugin_action_links_' . plugin_basename( VAWC_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=vawc_settings' ) ) . '">' . esc_html( vawc_t( 'Налаштування', 'Settings' ) ) . '</a>' );
	return $links;
} );

/* ====================================================================== */
/* 8. НАЛАШТУВАННЯ                                                         */
/* ====================================================================== */
function vawc_page_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Forbidden' );
	}
	$msg = '';
	if ( isset( $_POST['vawc_save'] ) && check_admin_referer( 'vawc_cfg' ) ) {
		update_option( 'vawc_rbg_api', sanitize_text_field( wp_unslash( isset( $_POST['rbg_api'] ) ? $_POST['rbg_api'] : '' ) ) );
		update_option( 'vawc_draft', isset( $_POST['draft'] ) ? '1' : '0' );
		vawc_pro_state( true );
		$lang = isset( $_POST['lang'] ) ? sanitize_key( $_POST['lang'] ) : 'auto';
		update_option( 'vawc_lang', in_array( $lang, array( 'auto', 'uk', 'en' ), true ) ? $lang : 'auto' );
		$valid = array_keys( get_editable_roles() );
		$roles = isset( $_POST['roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['roles'] ) ) : array();
		$roles = array_values( array_intersect( $roles, $valid ) );
		if ( ! in_array( 'administrator', $roles, true ) ) {
			$roles[] = 'administrator';
		}
		update_option( 'vawc_allowed_roles', $roles );
		$msg = '<div class="notice notice-success is-dismissible"><p>✅ ' . esc_html( vawc_t( 'Збережено!', 'Saved!' ) ) . '</p></div>';
	}
	if ( isset( $_POST['vawc_pro_refresh'] ) && check_admin_referer( 'vawc_cfg' ) ) {
		vawc_pro_state( true );
		$msg = '<div class="notice notice-success is-dismissible"><p>✅ ' . esc_html( vawc_t( 'Статус PRO оновлено.', 'PRO status refreshed.' ) ) . '</p></div>';
	}
	if ( isset( $_POST['vawc_check_update'] ) && check_admin_referer( 'vawc_cfg' ) ) {
		vawc_updater()->flush();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		$r = vawc_updater()->remote();
		if ( ! $r ) {
			$error = vawc_updater()->last_error();
			$msg = '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html( vawc_t( 'Не вдалося перевірити GitHub:', 'GitHub check failed:' ) ) . '</strong> ' . esc_html( $error ? $error : vawc_t( 'Невідома помилка. Перевірте доступ сервера до api.github.com.', 'Unknown error. Check server access to api.github.com.' ) ) . '</p></div>';
		} elseif ( version_compare( VAWC_VERSION, $r->version, '<' ) ) {
			$msg = '<div class="notice notice-info is-dismissible"><p>' . sprintf( esc_html( vawc_t( 'GitHub доступний. Знайдено версію %1$s (встановлено %2$s). Перейдіть на сторінку «Плагіни» та натисніть «Оновити».', 'GitHub is reachable. Version %1$s found (installed %2$s). Open Plugins and click Update.' ) ), '<strong>' . esc_html( $r->version ) . '</strong>', '<strong>' . esc_html( VAWC_VERSION ) . '</strong>' ) . '</p></div>';
		} else {
			$msg = '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html( vawc_t( 'Перевірку завершено. Встановлена версія: %1$s. Останній реліз GitHub: %2$s. Оновлення не потрібне.', 'Check complete. Installed version: %1$s. Latest GitHub release: %2$s. No update is needed.' ) ), '<strong>' . esc_html( VAWC_VERSION ) . '</strong>', '<strong>' . esc_html( $r->version ) . '</strong>' ) . '</p></div>';
		}
	}

	$rbg   = get_option( 'vawc_rbg_api', '' );
	$draft = get_option( 'vawc_draft', '1' );
	$roles = (array) get_option( 'vawc_allowed_roles', array( 'administrator', 'vawc_manager' ) );
	$lang  = get_option( 'vawc_lang', 'auto' );
	?>
	<div class="wrap">
		<h1>
			⚙️ Voice ADD for WooCommerce PRO
			<span style="font-size:14px;color:#666;font-weight:400">v<?php echo esc_html( VAWC_VERSION ); ?></span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=vawc_main' ) ); ?>" class="page-title-action">🎤 <?php echo esc_html( vawc_t( 'Перейти на плагін', 'Go to plugin' ) ); ?></a>
		</h1>
		<?php echo $msg; // phpcs:ignore ?>

		<form method="post"><?php wp_nonce_field( 'vawc_cfg' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th><label>Remove.bg API Key</label></th>
					<td><input type="text" name="rbg_api" value="<?php echo esc_attr( $rbg ); ?>" class="regular-text code" autocomplete="off">
					<p class="description"><?php echo esc_html( vawc_t( 'Для прибирання фону на фото. Ключ: remove.bg/api. Без ключа вибір фону вимкнено.', 'For background removal on photos. Get a key at remove.bg/api. Without a key the background picker is disabled.' ) ); ?></p></td>
				</tr>
				<tr>
					<th><?php echo esc_html( vawc_t( 'Статус нового запису', 'New item status' ) ); ?></th>
					<td><label><input type="checkbox" name="draft" value="1" <?php checked( $draft, '1' ); ?>> <?php echo esc_html( vawc_t( 'Зберігати як чернетку', 'Save as draft' ) ); ?></label></td>
				</tr>
				<tr>
					<th><?php echo esc_html( vawc_t( 'Мова плагіна', 'Plugin language' ) ); ?></th>
					<td><select name="lang">
						<option value="auto" <?php selected( $lang, 'auto' ); ?>><?php echo esc_html( vawc_t( 'Автоматично (мова сайту)', 'Auto (site language)' ) ); ?></option>
						<option value="uk" <?php selected( $lang, 'uk' ); ?>>Українська</option>
						<option value="en" <?php selected( $lang, 'en' ); ?>>English</option>
					</select>
					<p class="description"><?php echo esc_html( vawc_t( 'Мова інтерфейсу, маяків та розпізнавання голосу.', 'Interface, beacon words and speech recognition language.' ) ); ?></p></td>
				</tr>
				<tr>
					<th><?php echo esc_html( vawc_t( 'Тип користувачів з доступом', 'User roles with access' ) ); ?></th>
					<td>
						<?php foreach ( get_editable_roles() as $r_name => $r_info ) : ?>
							<label style="display:block;margin-bottom:3px">
								<input type="checkbox" name="roles[]" value="<?php echo esc_attr( $r_name ); ?>" <?php checked( in_array( $r_name, $roles, true ) ); ?> <?php disabled( 'administrator' === $r_name ); ?>>
								<?php echo esc_html( translate_user_role( $r_info['name'] ) ); ?>
							</label>
						<?php endforeach; ?>
						<p class="description"><?php echo esc_html( vawc_t( 'Ці ролі бачать плагін і можуть ним працювати. Адміністратор має доступ завжди. Роль «Менеджер плагіна» створюється автоматично при встановленні.', 'These roles can see and use the plugin. Administrators always have access. The “Plugin manager” role is created automatically on install.' ) ); ?></p>
					</td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" name="vawc_save" value="1" class="button button-primary"><?php echo esc_html( vawc_t( 'Зберегти', 'Save' ) ); ?></button>
				<button type="submit" name="vawc_check_update" value="1" class="button"><?php echo esc_html( vawc_t( 'Перевірити оновлення (GitHub)', 'Check for updates (GitHub)' ) ); ?></button>
			</p>
		</form>

	</div>
	<?php
}

/* ====================================================================== */
/* 9. ГОЛОВНА СТОРІНКА                                                     */
/* ====================================================================== */
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false === strpos( $hook, 'vawc_main' ) ) {
		return;
	}
	wp_enqueue_style( 'vawc-app', VAWC_URL . 'assets/app.css', array(), VAWC_VERSION );
	wp_enqueue_script( 'vawc-app', VAWC_URL . 'assets/app.js', array(), VAWC_VERSION, true );

	$fields = array();
	foreach ( vawc_fields() as $d ) {
		$al = array( $d['ua'], $d['en'] );
		if ( ! empty( $d['aliases'] ) ) {
			$al = array_merge( $al, $d['aliases'] );
		}
		$fields[] = array(
			'key'     => $d['key'],
			'label'   => vawc_label( $d ),
			'aliases' => array_values( array_unique( array_filter( array_map( 'vawc_norm', $al ) ) ) ),
			'kind'    => $d['kind'],
			'tpl'     => ! empty( $d['tpl'] ),
			'join'    => isset( $d['join'] ) ? $d['join'] : ' ',
		);
	}
	$S = array(
		'mic'        => '🎤 ' . vawc_t( 'ДИКТУВАТИ', 'DICTATE' ),
		'micStop'    => '🛑 ' . vawc_t( 'ЗУПИНИТИ', 'STOP' ),
		'save'       => '➕ ' . ( '1' === get_option( 'vawc_draft', '1' ) ? vawc_t( 'ЗБЕРЕГТИ ЯК ЧЕРНЕТКУ', 'SAVE AS DRAFT' ) : vawc_t( 'ОПУБЛІКУВАТИ', 'PUBLISH' ) ),
		'saving'     => '⏳ ' . vawc_t( 'Зберігаю...', 'Saving...' ),
		'noSpeech'   => vawc_t( 'Ваш браузер не підтримує розпізнавання голосу. Використовуйте Chrome (Android/ПК) через HTTPS.', 'Your browser does not support speech recognition. Use Chrome (Android/PC) over HTTPS.' ),
		'noCam'      => vawc_t( 'Камера недоступна. Можна додати фото з галереї.', 'Camera unavailable. You can add photos from the gallery.' ),
		'listening'  => vawc_t( 'Слухаю…', 'Listening…' ),
		'target'     => vawc_t( 'Диктуєте в поле', 'Dictating into' ),
		'created'    => vawc_t( 'Створено!', 'Created!' ),
		'edit'       => vawc_t( 'Відкрити', 'Open' ),
		'limit'      => vawc_t( 'Безкоштовний ліміт вичерпано. Придбайте PRO.', 'Free limit reached. Please buy PRO.' ),
		'bgWork'     => vawc_t( 'Прибираю фон', 'Removing background' ),
		'bgFail'     => vawc_t( 'Не вдалося прибрати фон — збережено оригінал', 'Background removal failed — original saved' ),
		'importing'  => vawc_t( 'Імпортую…', 'Importing…' ),
		'importDone' => vawc_t( 'Імпорт завершено', 'Import finished' ),
		'created_n'  => vawc_t( 'створено', 'created' ),
		'failed_n'   => vawc_t( 'помилок', 'failed' ),
		'pickCsv'    => vawc_t( 'Виберіть CSV-файл', 'Choose a CSV file' ),
		'netErr'     => vawc_t( 'Помилка зʼєднання', 'Connection error' ),
		'remove'     => vawc_t( 'Натисніть, щоб видалити фото', 'Tap to remove photo' ),
		'printTitle' => vawc_t( 'Інструкція', 'Instruction' ),
	);
	wp_localize_script(
		'vawc-app',
		'VA_CFG',
		array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'vawc_nonce' ),
			'actions' => array( 'save' => 'vawc_save', 'bg' => 'vawc_remove_bg', 'import' => 'vawc_import',  ),
			'attrNames' => array_map( function ( $a ) { return $a['label']; }, vawc_attr_defs() ),
			'lang'    => vawc_en() ? 'en-US' : 'uk-UA',
			'hasRbg'  => '' !== (string) get_option( 'vawc_rbg_api', '' ),
			'fields'  => $fields,
			'tpl'     => vawc_template(),
			'S'       => $S,
		)
	);
} );

function vawc_page_main() {
	if ( ! current_user_can( 'vawc_use' ) ) {
		wp_die( esc_html( vawc_t( 'Доступ заборонено', 'Access denied' ) ) );
	}
	$pro_notice = '';
	if ( ! empty( $_GET['vawc_refresh_pro'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'vawc_refresh_pro' ) ) {
		vawc_service_info( true );
		vawc_pro_state( true );
		$pro_notice = '<div class="notice notice-info is-dismissible"><p>' . esc_html( vawc_t( 'Статус PRO та ціну оновлено з UA Pay Box.', 'PRO status and pricing refreshed from UA Pay Box.' ) ) . '</p></div>';
	}
	$pro     = vawc_is_pro();
	$paybox_info = vawc_service_info();
	$paybox_info = vawc_service_info();
	$draft   = '1' === get_option( 'vawc_draft', '1' );
	$has_rbg = '' !== (string) get_option( 'vawc_rbg_api', '' );
	$exp_url = add_query_arg( array( 'action' => 'vawc_export', 'nonce' => wp_create_nonce( 'vawc_nonce' ) ), admin_url( 'admin-ajax.php' ) );
	?>
	<div class="wrap va-wrap" id="va_app">
		<div class="va-head">
			<h1>🎤 Voice ADD for WooCommerce PRO <sup>v<?php echo esc_html( VAWC_VERSION ); ?></sup></h1>
			<div class="va-head-btns">
				<button type="button" class="button" id="va_go_instr">📖 <?php echo esc_html( vawc_t( 'Інструкція', 'Instructions' ) ); ?></button>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vawc_settings' ) ); ?>">⚙️ <?php echo esc_html( vawc_t( 'Налаштування', 'Settings' ) ); ?></a>
				<?php endif; ?>
			</div>
		</div>

		<?php echo $pro_notice; // phpcs:ignore ?>
		<?php $pst = vawc_pro_state(); ?>
		<?php if ( $pro ) : ?>
			<div class="va-pro-bar va-pro-ok">✅ PRO — <?php echo esc_html( vawc_t( 'необмежена кількість товарів', 'unlimited products' ) ); ?></div>
		<?php else : ?>
			<div class="va-pro-card">
				<div class="va-pro-card__top">
					<strong>FREE — <?php echo esc_html( vawc_t( 'безкоштовний тариф', 'free plan' ) ); ?></strong>
					<span>📦 <?php echo esc_html( vawc_t( 'Залишилося товарів:', 'Products remaining:' ) ); ?> <strong id="va_left"><?php echo (int) vawc_remaining(); ?></strong> / <?php echo (int) vawc_limit(); ?></span>
				</div>
				<p><?php echo esc_html( vawc_t( 'Безкоштовно можна створити 25 товарів. Рекомендуємо оформити PRO до вичерпання безкоштовного ліміту, щоб і надалі створювати товари без обмежень.', 'Create 25 products for free. We recommend upgrading to PRO before reaching the free limit to continue creating products without restrictions.' ) ); ?></p>
				<div class="va-pro-card__upgrade">
					<div><strong>PRO</strong> <?php $vawc_price = vawc_pro_price(); if ( $vawc_price ) : ?>· <?php echo esc_html( $vawc_price ); ?><?php else : ?>· <?php echo esc_html( vawc_t( 'Ціна тимчасово недоступна', 'Price temporarily unavailable' ) ); ?><?php endif; ?></div>
					<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
						<?php echo vawc_buy_button( vawc_t( 'Придбати PRO', 'Buy PRO' ) ); // phpcs:ignore ?>
						<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=vawc_main&vawc_refresh_pro=1' ), 'vawc_refresh_pro' ) ); ?>">🔄 <?php echo esc_html( vawc_t( 'Перевірити оплату', 'Check payment' ) ); ?></a>
					</div>
				</div>
<?php if ( ! $pro && ! empty( $paybox_info['privat_enabled'] ) ) : ?>
				<div class="va-pro-privat" style="margin-top:12px;padding:12px;border:1px solid #dcdcde;border-radius:8px;background:#fff">
					<strong>💳 <?php echo esc_html( vawc_t( 'Оплата через Приват Конверт', 'Pay with Privat Konvert' ) ); ?></strong>
					<form id="vawc_privat_form" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" style="margin-top:8px">
						<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'vawc_privat_request' ) ); ?>">
						<?php if ( 'domain' === ( $paybox_info['privat_identity'] ?? 'email' ) ) : ?>
							<p style="margin:6px 0"><?php echo esc_html( vawc_t( 'Ліцензія буде прив’язана до домену:', 'The license will be bound to this domain:' ) ); ?> <code><?php echo esc_html( vawc_site_domain() ); ?></code></p>
						<?php else : ?>
							<label style="display:block;margin:8px 0"><?php echo esc_html( vawc_t( 'Email покупця', 'Purchaser email' ) ); ?><br>
								<input type="email" name="identity" value="<?php echo esc_attr( sanitize_email( get_option( 'admin_email' ) ) ); ?>" required class="regular-text" style="max-width:100%">
							</label>
						<?php endif; ?>
						<?php if ( ! empty( $paybox_info['privat_block_russian'] ) ) : ?>
							<fieldset style="margin:8px 0"><legend><?php echo esc_html( vawc_t( 'Чий Крим?', 'Whose is Crimea?' ) ); ?></legend>
								<label style="margin-right:12px"><input type="radio" name="crimea" value="ukrainian"> <?php echo esc_html( vawc_t( 'Український', 'Ukrainian' ) ); ?></label>
								<label style="margin-right:12px"><input type="radio" name="crimea" value="russian"> <?php echo esc_html( vawc_t( 'Російський', 'Russian' ) ); ?></label>
								<label><input type="radio" name="crimea" value="crimean"> <?php echo esc_html( vawc_t( 'Кримський', 'Crimean' ) ); ?></label>
							</fieldset>
						<?php endif; ?>
						<button type="submit" class="button button-secondary"><?php echo esc_html( vawc_t( 'Створити заявку та перейти до оплати', 'Create request and continue to payment' ) ); ?></button>
					</form>
					<div id="vawc_privat_result" role="status" aria-live="polite" style="margin-top:10px"></div>
				</div>
				<script>
				(function () {
					var form = document.getElementById('vawc_privat_form');
					if (!form) return;
					form.addEventListener('submit', async function (event) {
						event.preventDefault();
						var result = document.getElementById('vawc_privat_result');
						var button = form.querySelector('button[type="submit"]');
						var data = new FormData(form);
						data.append('action', 'vawc_privat_request');
						button.disabled = true;
						result.textContent = <?php echo wp_json_encode( vawc_t( 'Створюю заявку…', 'Creating request…' ) ); ?>;
						try {
							var response = await fetch(form.getAttribute('data-ajax'), { method: 'POST', credentials: 'same-origin', body: data });
							var payload = await response.json();
							if (!payload || !payload.success) {
								var error = payload && payload.data && payload.data.message ? payload.data.message : <?php echo wp_json_encode( vawc_t( 'Помилка запиту до UA Pay Box.', 'UA Pay Box request failed.' ) ); ?>;
								throw new Error(error);
							}
							var d = payload.data || {};
							result.textContent = '';
							function line(label, value) {
								if (!value) return;
								var p = document.createElement('p');
								p.style.margin = '6px 0';
								var strong = document.createElement('strong');
								strong.textContent = label + ': ';
								p.appendChild(strong);
								p.appendChild(document.createTextNode(value));
								result.appendChild(p);
							}
							line(<?php echo wp_json_encode( vawc_t( 'Отримувач', 'Payee' ) ); ?>, d.payee);
							line(<?php echo wp_json_encode( vawc_t( 'Реквізити', 'Payment details' ) ); ?>, d.details);
							line(<?php echo wp_json_encode( vawc_t( 'Коментар до платежу', 'Payment comment' ) ); ?>, d.comment);
							line(<?php echo wp_json_encode( vawc_t( 'Термін PRO', 'PRO term' ) ); ?>, d.term_label);
							line('', d.notice);
							if (d.payment_url) {
								var a = document.createElement('a');
								a.href = d.payment_url;
								a.target = '_blank';
								a.rel = 'noopener noreferrer';
								a.className = 'button button-primary';
								a.textContent = <?php echo wp_json_encode( vawc_t( 'Відкрити Приват Конверт', 'Open Privat Konvert' ) ); ?>;
								result.appendChild(a);
							}
						} catch (error) {
							result.textContent = error && error.message ? error.message : <?php echo wp_json_encode( vawc_t( 'Не вдалося створити заявку.', 'Could not create request.' ) ); ?>;
						} finally {
							button.disabled = false;
						}
					});
				})();
				</script>
			<?php endif; ?>

				<small><?php echo esc_html( vawc_t( 'Разова оплата · безстроковий доступ · безкоштовні оновлення · пріоритетна підтримка. Якщо валюта оплати відрізняється від гривні, банк покупця перерахує суму в гривні за власним курсом.', 'One-time payment · lifetime access · free updates · priority support. If the payment currency differs from UAH, the buyer’s bank converts the amount into UAH using its own exchange rate.' ) ); ?></small>
			</div>
		<?php endif; ?>

		<video id="va_cam" autoplay playsinline muted></video>
		<div id="va_gal" class="va-gal"></div>

		<div id="va_bg_wrap" class="va-bg" style="display:none">
			<strong><?php echo esc_html( vawc_t( 'Фон:', 'Background:' ) ); ?></strong>
			<?php if ( $has_rbg ) : ?>
				<label><input type="radio" name="va_bg" value="original" checked> <?php echo esc_html( vawc_t( 'Оригінал', 'Original' ) ); ?></label>
				<label><input type="radio" name="va_bg" value="transparent"> <?php echo esc_html( vawc_t( 'Прозорий', 'Transparent' ) ); ?></label>
				<label><input type="radio" name="va_bg" value="ffffff"> <?php echo esc_html( vawc_t( 'Білий', 'White' ) ); ?></label>
			<?php else : ?>
				<span class="va-muted"><?php echo esc_html( vawc_t( 'вкажіть Remove.bg API Key в налаштуваннях', 'set the Remove.bg API key in settings' ) ); ?></span>
			<?php endif; ?>
		</div>

		<div class="va-row">
			<button type="button" id="va_photo" class="va-btn va-blue" style="flex:3">📷 <?php echo esc_html( vawc_t( 'ФОТО', 'PHOTO' ) ); ?></button>
			<button type="button" id="va_file" class="va-btn va-gray" style="flex:2">🖼️ <?php echo esc_html( vawc_t( 'З ГАЛЕРЕЇ', 'GALLERY' ) ); ?></button>
			<button type="button" id="va_clr" class="va-btn va-gray" style="flex:1">❌</button>
			<input type="file" id="va_files" accept="image/*" multiple hidden>
		</div>

		<div id="va_target" class="va-target" hidden></div>
		<textarea id="va_ta" rows="<?php echo (int) min( 22, max( 10, count( vawc_fields() ) + 2 ) ); ?>" spellcheck="false"><?php echo esc_textarea( vawc_template() ); ?></textarea>

		<button type="button" id="va_mic" class="va-btn va-mic">🎤 <?php echo esc_html( vawc_t( 'ДИКТУВАТИ', 'DICTATE' ) ); ?></button>
		<button type="button" id="va_save" class="va-btn va-save">➕ <?php echo esc_html( $draft ? vawc_t( 'ЗБЕРЕГТИ ЯК ЧЕРНЕТКУ', 'SAVE AS DRAFT' ) : vawc_t( 'ОПУБЛІКУВАТИ', 'PUBLISH' ) ); ?></button>
		<div id="va_msg" class="va-msg"></div>

		<!-- CSV -->
		<div class="va-card" id="va_csv">
			<h2>📥 <?php echo esc_html( vawc_t( 'Імпорт / експорт CSV', 'CSV import / export' ) ); ?></h2>
			<p class="va-muted"><?php echo esc_html( vawc_t( 'Колонки: див. інструкцію нижче. Роздільник «;» або «,» визначається автоматично.', 'Columns: see the instructions below. Delimiter “;” or “,” is detected automatically.' ) ); ?></p>
			<div class="va-row">
				<input type="file" id="va_csv_file" accept=".csv,text/csv">
				<button type="button" id="va_import" class="va-btn va-blue">📥 <?php echo esc_html( vawc_t( 'Імпортувати CSV', 'Import CSV' ) ); ?></button>
			</div>
			<p>
				<a class="button" href="<?php echo esc_url( $exp_url . '&tpl=1' ); ?>">⬇️ <?php echo esc_html( vawc_t( 'Шаблон CSV', 'CSV template' ) ); ?></a>
				<a class="button" href="<?php echo esc_url( $exp_url . '&sep=semi' ); ?>">📤 <?php echo esc_html( vawc_t( 'Експорт (Excel «;»)', 'Export (Excel “;”)' ) ); ?></a>
				<a class="button" href="<?php echo esc_url( $exp_url . '&sep=comma' ); ?>">📤 <?php echo esc_html( vawc_t( 'Експорт («,»)', 'Export (“,”)' ) ); ?></a>
			</p>
			<div id="va_csv_msg" class="va-msg"></div>
		</div>



		<div id="va_instr" class="va-instr-wrap">
			<h2>📖 <?php echo esc_html( vawc_t( 'Інструкції', 'Instructions' ) ); ?></h2>
			<?php vawc_render_instructions(); ?>
		</div>
		<?php vawc_render_remote_footer(); ?>
	</div>
	<?php
}

/** Зовнішній футер/банер з UA Project Manager через публічний REST API (без внутрішніх класів). */
function vawc_render_remote_footer() {
	$cache_key = 'vawc_remote_footer_cfg';
	$cfg       = get_transient( $cache_key );
	if ( ! is_array( $cfg ) ) {
		$cfg = array( 'all_projects_url' => '', 'project_banner_html' => '', 'ad_html' => '' );
		$hub = vawc_paybox_url();
		$r1  = wp_remote_get( $hub . '/wp-json/uapm/v1/project-config/voice-add-woocommerce', array( 'timeout' => 5 ) );
		if ( ! is_wp_error( $r1 ) && 200 === (int) wp_remote_retrieve_response_code( $r1 ) ) {
			$d1 = json_decode( wp_remote_retrieve_body( $r1 ), true );
			if ( is_array( $d1 ) ) {
				$cfg['all_projects_url']    = ! empty( $d1['all_projects_url'] ) ? esc_url_raw( $d1['all_projects_url'] ) : '';
				$cfg['project_banner_html'] = ! empty( $d1['project_banner_html'] ) ? (string) $d1['project_banner_html'] : '';
			}
		}
		$r2 = wp_remote_get( $hub . '/wp-json/uapm/v1/ad/voice-add-woocommerce', array( 'timeout' => 5 ) );
		if ( ! is_wp_error( $r2 ) && 200 === (int) wp_remote_retrieve_response_code( $r2 ) ) {
			$d2 = json_decode( wp_remote_retrieve_body( $r2 ), true );
			if ( is_array( $d2 ) && ! empty( $d2['html'] ) ) {
				$cfg['ad_html'] = (string) $d2['html'];
			}
		}
		set_transient( $cache_key, $cfg, 30 * MINUTE_IN_SECONDS );
	}
	if ( empty( $cfg['all_projects_url'] ) && empty( $cfg['project_banner_html'] ) && empty( $cfg['ad_html'] ) ) {
		return;
	}
	echo '<div class="va-remote-footer" style="margin-top:20px;padding-top:14px;border-top:1px solid #dcdcde;">';
	if ( ! empty( $cfg['ad_html'] ) ) {
		echo '<div class="va-remote-ad" style="margin-bottom:12px;">' . wp_kses_post( $cfg['ad_html'] ) . '</div>';
	} elseif ( ! empty( $cfg['project_banner_html'] ) ) {
		echo '<div class="va-remote-banner" style="margin-bottom:12px;">' . wp_kses_post( $cfg['project_banner_html'] ) . '</div>';
	}
	if ( ! empty( $cfg['all_projects_url'] ) ) {
		echo '<p><a class="button" href="' . esc_url( $cfg['all_projects_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( vawc_t( 'Всі проєкти', 'All projects' ) ) . '</a></p>';
	}
	echo '</div>';
}

/* ====================================================================== */
/* 10. ІНСТРУКЦІЇ (поля підтягуються з магазину / HivePress)               */
/* ====================================================================== */
function vawc_instr_open( $id, $title ) {
	echo '<section class="va-instr" id="' . esc_attr( $id ) . '"><div class="va-instr-head"><h3>' . esc_html( $title ) . '</h3>';
	echo '<button type="button" class="button va-print" data-target="' . esc_attr( $id ) . '">🖨️ ' . esc_html( vawc_t( 'Роздрукувати', 'Print' ) ) . '</button></div><div class="va-instr-body">';
}
function vawc_instr_close() { echo '</div></section>'; }

function vawc_render_instructions() {
	// 1. Як диктувати
	vawc_instr_open( 'va_i_how', vawc_t( '1. Як диктувати', '1. How to dictate' ) );
	echo '<ol>';
	echo '<li>' . esc_html( vawc_t( 'Натисніть «ДИКТУВАТИ» і дозвольте мікрофон (потрібен HTTPS і браузер Chrome).', 'Press “DICTATE” and allow the microphone (HTTPS and Chrome are required).' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Скажіть слово-маяк, наприклад «Назва». Курсор одразу з’явиться в цьому рядку після двокрапки.', 'Say a beacon word, e.g. “Name”. The cursor jumps to that line right after the colon.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Скажіть значення — воно запишеться саме в цей рядок (напр. «холодильник Samsung»).', 'Say the value — it is written into that line (e.g. “Samsung refrigerator”).' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Скажіть наступний маяк — курсор перейде далі. Якщо повторити маяк, старе значення замінюється новим.', 'Say the next beacon — the cursor moves on. Repeating a beacon replaces the old value.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Для списків (мітки) говоріть значення з паузами або кажіть «кома».', 'For lists (tags) speak values with pauses or say “comma”.' ) ) . '</li>';
	echo '<li><b>' . esc_html( vawc_t( 'Атрибути:', 'Attributes:' ) ) . '</b> ' . esc_html( vawc_t( 'у вікні лише маяк «Атрибут». Кажіть: «Атрибут колір значення червоний значення жовтий Атрибут стан значення новий» — плагін сам створить рядки «Атрибут Колір: червоний, жовтий» та «Атрибут Стан: новий».', 'the window holds only the “Attribute” beacon. Say: “Attribute color value red value yellow Attribute condition value new” — the plugin creates the lines “Attribute Color: red, yellow” and “Attribute Condition: new”.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Текст у полі можна виправляти вручну в будь-який момент.', 'You can edit the text by hand at any moment.' ) ) . '</li>';
	echo '</ol>';
	echo '<p><strong>' . esc_html( vawc_t( 'Приклад:', 'Example:' ) ) . '</strong> ' . esc_html( vawc_t( '«Назва» → «холодильник Samsung» → «Ціна» → «15000» → «Категорія» → «Побутова техніка»', '“Name” → “Samsung refrigerator” → “Price” → “15000” → “Category” → “Appliances”' ) ) . '</p>';
	vawc_instr_close();

	// 2. Таблиця маяків
	vawc_instr_open( 'va_i_fields', vawc_t( '2. Маяки (поля)', '2. Beacons (fields)' ) );
	echo '<table class="va-table"><thead><tr><th>' . esc_html( vawc_t( 'Скажіть', 'Say' ) ) . '</th><th>' . esc_html( vawc_t( 'Що записується', 'What is saved' ) ) . '</th><th>' . esc_html( vawc_t( 'Приклад значення', 'Example value' ) ) . '</th></tr></thead><tbody>';
	foreach ( vawc_fields() as $d ) {
		$ex   = isset( $d['ex'] ) ? ( vawc_en() ? $d['ex'][1] : $d['ex'][0] ) : '';
		$desc = isset( $d['desc'] ) ? ( vawc_en() ? $d['desc'][1] : $d['desc'][0] ) : '';
		echo '<tr><td><b>' . esc_html( vawc_label( $d ) ) . '</b></td><td>' . esc_html( $desc ) . '</td><td class="va-muted">' . esc_html( $ex ) . '</td></tr>';
	}
	echo '</tbody></table>';
	vawc_instr_close();

	// 3+. Блоки конкретного плагіна (атрибути, варіації, категорії…)
	foreach ( vawc_extra_instructions() as $blk ) {
		vawc_instr_open( $blk['id'], $blk['title'] );
		echo $blk['html']; // phpcs:ignore -- HTML сформовано в плагіні, значення екрановано
		vawc_instr_close();
	}

	// CSV
	vawc_instr_open( 'va_i_csv', vawc_t( 'Імпорт та експорт CSV', 'CSV import and export' ) );
	$cols = vawc_csv_columns();
	echo '<p>' . esc_html( vawc_t( 'Перший рядок — назви колонок. Підтримуються такі колонки (регістр не важливий):', 'The first row holds column names. Supported columns (case-insensitive):' ) ) . '</p>';
	echo '<p><code>' . esc_html( implode( ' ; ', array_map( function ( $c ) { return $c[0]; }, $cols ) ) ) . '</code></p>';
	echo '<p>' . esc_html( vawc_t( 'Кілька значень (категорії, мітки, значення атрибутів) розділяйте комою. Колонка Images — посилання на фото через кому. Натисніть «Шаблон CSV», щоб завантажити готовий приклад.', 'Separate multiple values (categories, tags, attribute values) with commas. The Images column holds photo URLs separated by commas. Press “CSV template” to download a ready example.' ) ) . '</p>';
	vawc_instr_close();

	// Фон
	vawc_instr_open( 'va_i_bg', vawc_t( 'Фото та прибирання фону', 'Photos and background removal' ) );
	echo '<ul><li>' . esc_html( vawc_t( 'Кнопка «ФОТО» знімає з камери, «З ГАЛЕРЕЇ» — додає готові фото. Натисніть на мініатюру, щоб видалити.', '“PHOTO” shoots from the camera, “GALLERY” adds existing photos. Tap a thumbnail to delete it.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Фон: «Оригінал» — без змін; «Прозорий» — PNG без фону; «Білий» — чисто білий фон. Працює через remove.bg (ключ у налаштуваннях).', 'Background: “Original” — unchanged; “Transparent” — PNG with no background; “White” — plain white. Powered by remove.bg (key in settings).' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Перше фото стає головним.', 'The first photo becomes the main one.' ) ) . '</li></ul>';
	vawc_instr_close();
}

/* ====================================================================== */
/* 11. AJAX                                                                */
/* ====================================================================== */
function vawc_ajax_guard() {
	if ( ! check_ajax_referer( 'vawc_nonce', 'nonce', false ) ) {
		wp_send_json_error( vawc_t( 'Сесія застаріла — оновіть сторінку', 'Session expired — reload the page' ) );
	}
	if ( ! current_user_can( 'vawc_use' ) ) {
		wp_send_json_error( vawc_t( 'Немає прав', 'No permission' ) );
	}
}

add_action( 'wp_ajax_vawc_save', function () {
	vawc_ajax_guard();
	if ( ! vawc_can_create( 1 ) ) {
		wp_send_json_error( vawc_t( 'Безкоштовний ліміт вичерпано. Придбайте PRO.', 'Free limit reached. Please buy PRO.' ) );
	}
	$raw  = sanitize_textarea_field( wp_unslash( isset( $_POST['text'] ) ? $_POST['text'] : '' ) );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON base64 data URIs verified in vawc_save_images().
	$imgs = json_decode( wp_unslash( isset( $_POST['images'] ) ? $_POST['images'] : '[]' ), true );
	$imgs = is_array( $imgs ) ? $imgs : array();

	$res = vawc_create_item( vawc_parse_text( $raw ), $imgs, array() );
	if ( is_wp_error( $res ) ) {
		wp_send_json_error( $res->get_error_message() );
	}
	if ( ! vawc_is_pro() ) {
		vawc_inc( 1 );
	}
	$res['left'] = vawc_is_pro() ? -1 : vawc_remaining();
	wp_send_json_success( $res );
} );

add_action( 'wp_ajax_vawc_remove_bg', function () {
	vawc_ajax_guard();
	$key = (string) get_option( 'vawc_rbg_api', '' );
	if ( '' === $key ) {
		wp_send_json_error( 'No API key' );
	}
	$img = wp_unslash( isset( $_POST['image'] ) ? $_POST['image'] : '' );
	$bg  = isset( $_POST['bg'] ) ? sanitize_key( $_POST['bg'] ) : 'transparent';
	$p   = is_string( $img ) ? strpos( $img, 'base64,' ) : false;
	if ( false === $p ) {
		wp_send_json_error( 'Bad image' );
	}
	$body = array( 'image_file_b64' => substr( $img, $p + 7 ), 'size' => 'auto', 'format' => 'png' );
	if ( 'ffffff' === $bg ) {
		$body['bg_color'] = 'ffffff';
	}
	$r = wp_remote_post( 'https://api.remove.bg/v1.0/removebg', array( 'timeout' => 90, 'headers' => array( 'X-Api-Key' => $key ), 'body' => $body ) );
	if ( is_wp_error( $r ) ) {
		wp_send_json_error( $r->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	if ( 200 !== $code ) {
		$j   = json_decode( wp_remote_retrieve_body( $r ), true );
		$err = isset( $j['errors'][0]['title'] ) ? $j['errors'][0]['title'] : 'HTTP ' . $code;
		wp_send_json_error( $err );
	}
	wp_send_json_success( array( 'image' => 'data:image/png;base64,' . base64_encode( wp_remote_retrieve_body( $r ) ) ) );
} );

/* ---------- CSV ---------- */
/** Нормалізований заголовок колонки → ключ поля. */
function vawc_csv_header_map( array $header ) {
	$map   = vawc_field_map();
	$extra = vawc_csv_extra_aliases();
	$out   = array();
	foreach ( $header as $i => $h ) {
		$n = vawc_norm( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) );
		if ( isset( $extra[ $n ] ) ) {
			$out[ $i ] = $extra[ $n ];
		} elseif ( isset( $map[ $n ] ) ) {
			$out[ $i ] = $map[ $n ];
		}
	}
	return $out;
}

/** Імпорт із вже прочитаного тексту CSV (використовується AJAX-обробником і тестами). */
function vawc_import_csv_text( $content ) {
	$content = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $content );
	if ( ! mb_check_encoding( $content, 'UTF-8' ) ) {
		$content = mb_convert_encoding( $content, 'UTF-8', 'Windows-1251' );
	}
	$first = strtok( $content, "\n" );
	$delim = ( substr_count( (string) $first, ';' ) >= substr_count( (string) $first, ',' ) ) ? ';' : ',';

	$fh = fopen( 'php://temp', 'r+' );
	fwrite( $fh, $content );
	rewind( $fh );
	$header = fgetcsv( $fh, 0, $delim );
	if ( ! $header ) {
		return new WP_Error( 'empty', vawc_t( 'Порожній файл', 'Empty file' ) );
	}
	$hmap = vawc_csv_header_map( $header );
	if ( ! $hmap ) {
		return new WP_Error( 'cols', vawc_t( 'Не знайдено відомих колонок. Завантажте шаблон CSV.', 'No known columns found. Download the CSV template.' ) );
	}
	@set_time_limit( 300 );
	$created = 0; $failed = 0; $errors = array(); $stopped = false; $rows = 0;
	while ( ( $row = fgetcsv( $fh, 0, $delim ) ) !== false && $rows < 500 ) {
		if ( 1 === count( $row ) && '' === trim( (string) $row[0] ) ) {
			continue;
		}
		$rows++;
		if ( ! vawc_can_create( 1 ) ) {
			$stopped = true;
			break;
		}
		$data = array(); $urls = array();
		foreach ( $hmap as $i => $key ) {
			$v = isset( $row[ $i ] ) ? trim( (string) $row[ $i ] ) : '';
			if ( '' === $v ) {
				continue;
			}
			if ( '__images' === $key ) {
				$urls = array_filter( array_map( 'trim', explode( ',', $v ) ) );
			} else {
				$data[ $key ] = $v;
			}
		}
		$res = vawc_create_item( array( 'data' => $data, 'rep' => array(), 'custom' => array() ), array(), $urls );
		if ( is_wp_error( $res ) ) {
			$failed++;
			if ( count( $errors ) < 5 ) {
				$errors[] = '#' . $rows . ': ' . $res->get_error_message();
			}
			continue;
		}
		$created++;
		if ( ! vawc_is_pro() ) {
			vawc_inc( 1 );
		}
	}
	fclose( $fh );
	return array( 'created' => $created, 'failed' => $failed, 'errors' => $errors, 'stopped' => $stopped, 'left' => vawc_is_pro() ? -1 : vawc_remaining() );
}

add_action( 'wp_ajax_vawc_import', function () {
	vawc_ajax_guard();
	if ( empty( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) {
		wp_send_json_error( vawc_t( 'Файл не отримано', 'No file received' ) );
	}
	if ( ! preg_match( '/\.csv$/i', (string) $_FILES['file']['name'] ) || (int) $_FILES['file']['size'] > 5 * MB_IN_BYTES ) {
		wp_send_json_error( vawc_t( 'Потрібен файл .csv до 5 МБ', 'A .csv file up to 5 MB is required' ) );
	}
	$res = vawc_import_csv_text( file_get_contents( $_FILES['file']['tmp_name'] ) );
	if ( is_wp_error( $res ) ) {
		wp_send_json_error( $res->get_error_message() );
	}
	wp_send_json_success( $res );
} );

add_action( 'wp_ajax_vawc_export', function () {
	if ( ! check_ajax_referer( 'vawc_nonce', 'nonce', false ) || ! current_user_can( 'vawc_use' ) ) {
		wp_die( 'Forbidden', 403 );
	}
	$sep  = ( isset( $_GET['sep'] ) && 'comma' === $_GET['sep'] ) ? ',' : ';';
	$tpl  = ! empty( $_GET['tpl'] );
	$cols = vawc_csv_columns();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="voice-add-woocommerce-' . ( $tpl ? 'template' : 'export' ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );
	fputcsv( $out, array_map( function ( $c ) { return $c[0]; }, $cols ), $sep );
	foreach ( $tpl ? vawc_csv_example_rows( $cols ) : vawc_csv_export_rows( $cols ) as $r ) {
		fputcsv( $out, $r, $sep );
	}
	fclose( $out );
	exit;
} );
