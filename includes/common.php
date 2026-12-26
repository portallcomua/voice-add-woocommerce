<?php
/**
 * Спільне ядро Voice ADD (Voice ADD for WooCommerce).
 * Мова, роль, права, налаштування, головна сторінка, інструкції, пакетний CSV та збереження.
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
	$loc = strtolower( (string) ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() ) );
	return ( 0 === strpos( $loc, 'uk' ) ) ? 'uk' : 'en';
}
function vawc_en() { return 'en' === vawc_lang(); }
function vawc_t( $ua, $en ) { return vawc_en() ? $en : $ua; }
function vawc_norm( $s ) {
	$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
	$s = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $s );
	return trim( $s );
}

/* ====================================================================== */
/* 2–3. БЕЗКОШТОВНИЙ РЕЖИМ (заглушки, коли includes/pro.php відсутній)    */
/* ====================================================================== */
if ( ! function_exists( 'vawc_pro_module_loaded' ) ) {
	function vawc_pro_module_loaded() { return false; }
	function vawc_is_pro() { return true; }
	function vawc_limit() { return 0; }
	function vawc_count() { return 0; }
	function vawc_inc( $n = 1 ) {}
	function vawc_remaining() { return -1; }
	function vawc_can_create( $n = 1 ) { return true; }
	function vawc_render_pro_card( $pro ) {
		$url = 'https://uaserver.pp.ua/voice-add-woocommerce-pro/';
		echo '<div class="va-pro-bar va-pro-ok" style="justify-content:space-between">';
		echo '<span>✅ ' . esc_html( vawc_t( 'Вільна версія — без обмеження кількості товарів.', 'Free edition — unlimited products.' ) ) . '</span>';
		echo '<a class="button button-small" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( vawc_t( 'Докладніше про розширену версію', 'Learn about the extended edition' ) ) . '</a>';
		echo '</div>';
	}
	function vawc_render_remote_footer( $force = false ) {
		echo '<div class="va-remote-footer" style="margin-top:20px;padding-top:14px;border-top:1px solid #dcdcde;">';
		echo '<p><a class="button" href="https://uaserver.pp.ua/" target="_blank" rel="noopener noreferrer">🔌 ' . esc_html( vawc_t( 'Всі плагіни', 'All plugins' ) ) . '</a></p>';
		echo '</div>';
	}
}

/* ====================================================================== */
/* 4. РОЛЬ, ПРАВА, АКТИВАЦІЯ                                               */
/* ====================================================================== */
function vawc_setup() {
	$role = get_role( 'vawc_manager' );
	if ( ! $role ) {
		add_role( 'vawc_manager', vawc_t( 'Менеджер плагіна voice-add-woocommerce', 'Plugin manager (voice-add-woocommerce)' ), vawc_role_caps() );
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
	delete_transient( 'vawc_remote_footer_cfg' );
	delete_transient( 'vawc_remote_footer_cfg_v2' );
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
				continue;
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
	$title = vawc_pro_module_loaded() ? 'Voice ADD for WooCommerce PRO' : 'Voice ADD for WooCommerce';
	add_menu_page( $title, 'Voice ADD WC', 'vawc_use', 'vawc_main', 'vawc_page_main', 'dashicons-microphone', 30 );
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
		wp_die( esc_html( vawc_t( 'Доступ заборонено', 'Access denied' ) ) );
	}
	$has_pro = vawc_pro_module_loaded();
	$msg     = '';
	$force_footer = false;
	if ( isset( $_POST['vawc_save'] ) && check_admin_referer( 'vawc_cfg' ) ) {
		if ( $has_pro ) {
			if ( isset( $_POST['rbg_api'] ) ) {
				update_option( 'vawc_rbg_api', sanitize_text_field( wp_unslash( $_POST['rbg_api'] ) ) );
			}
			if ( isset( $_POST['rbg_provider'] ) ) {
				$allowed_p = function_exists( 'vawc_bg_providers' ) ? array_keys( vawc_bg_providers() ) : array( 'poof', 'cutoutlabs', 'photoroom', 'clipdrop', 'custom' );
				$prov      = sanitize_key( wp_unslash( $_POST['rbg_provider'] ) );
				update_option( 'vawc_rbg_provider', in_array( $prov, $allowed_p, true ) ? $prov : 'poof' );
			}
			if ( isset( $_POST['rbg_url'] ) ) {
				$raw_url = esc_url_raw( trim( (string) wp_unslash( $_POST['rbg_url'] ) ), array( 'https' ) );
				update_option( 'vawc_rbg_url', $raw_url );
			}
			if ( function_exists( 'vawc_pro_state' ) ) {
				vawc_pro_state( true );
			}
		}
		update_option( 'vawc_draft', isset( $_POST['draft'] ) ? '1' : '0' );
		$lang = isset( $_POST['lang'] ) ? sanitize_key( $_POST['lang'] ) : 'auto';
		update_option( 'vawc_lang', in_array( $lang, array( 'auto', 'uk', 'en' ), true ) ? $lang : 'auto' );
		$valid = array_keys( get_editable_roles() );
		$roles = isset( $_POST['roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['roles'] ) ) : array();
		$roles = array_values( array_intersect( $roles, $valid ) );
		if ( ! in_array( 'administrator', $roles, true ) ) {
			$roles[] = 'administrator';
		}
		update_option( 'vawc_allowed_roles', $roles );
		$force_footer = true;
		$msg = '<div class="notice notice-success is-dismissible"><p>✅ ' . esc_html( vawc_t( 'Збережено!', 'Saved!' ) ) . '</p></div>';
	}
	if ( $has_pro && isset( $_POST['vawc_check_update'] ) && check_admin_referer( 'vawc_cfg' ) && function_exists( 'vawc_updater' ) ) {
		vawc_updater()->flush();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		$r = vawc_updater()->remote();
		if ( ! $r ) {
			$error = vawc_updater()->last_error();
			$msg = '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html( vawc_t( 'Не вдалося перевірити оновлення:', 'Update check failed:' ) ) . '</strong> ' . esc_html( $error ? $error : vawc_t( 'Невідома помилка.', 'Unknown error.' ) ) . '</p></div>';
		} elseif ( version_compare( VAWC_VERSION, $r->version, '<' ) ) {
			$msg = '<div class="notice notice-info is-dismissible"><p>' . sprintf( esc_html( vawc_t( 'Знайдено нову версію %1$s (встановлено %2$s). Перейдіть на сторінку «Плагіни» та натисніть «Оновити».', 'Version %1$s found (installed %2$s). Open Plugins and click Update.' ) ), '<strong>' . esc_html( $r->version ) . '</strong>', '<strong>' . esc_html( VAWC_VERSION ) . '</strong>' ) . '</p></div>';
		} else {
			$msg = '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html( vawc_t( 'Перевірку завершено. Встановлена версія: %1$s. Останній реліз: %2$s. Оновлення не потрібне.', 'Check complete. Installed version: %1$s. Latest release: %2$s. No update is needed.' ) ), '<strong>' . esc_html( VAWC_VERSION ) . '</strong>', '<strong>' . esc_html( $r->version ) . '</strong>' ) . '</p></div>';
		}
	}
	$rbg          = get_option( 'vawc_rbg_api', '' );
	$rbg_provider = get_option( 'vawc_rbg_provider', '' );
	$rbg_url      = get_option( 'vawc_rbg_url', '' );
	$draft = get_option( 'vawc_draft', '1' );
	$roles = (array) get_option( 'vawc_allowed_roles', array( 'administrator', 'vawc_manager' ) );
	$lang  = get_option( 'vawc_lang', 'auto' );
	?>
	<div class="wrap">
		<h1>
			⚙️ <?php echo esc_html( $has_pro ? 'Voice ADD for WooCommerce PRO' : 'Voice ADD for WooCommerce' ); ?>
			<span style="font-size:14px;color:#666;font-weight:400">v<?php echo esc_html( VAWC_VERSION ); ?></span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=vawc_main' ) ); ?>" class="page-title-action">🎤 <?php echo esc_html( vawc_t( 'Перейти на плагін', 'Go to plugin' ) ); ?></a>
		</h1>
		<?php echo $msg; // phpcs:ignore ?>
		<form method="post"><?php wp_nonce_field( 'vawc_cfg' ); ?>
			<table class="form-table" role="presentation">
				<?php if ( $has_pro ) :
					$bg_providers = function_exists( 'vawc_bg_providers' ) ? vawc_bg_providers() : array();
					$selected_bg_provider = isset( $bg_providers[ $rbg_provider ] ) ? $rbg_provider : 'poof';
				?>
				<tr>
					<th><label for="va_rbg_provider"><?php echo esc_html( vawc_t( 'Сервіс прибирання фону', 'Background removal service' ) ); ?></label></th>
					<td>
						<?php if ( '' !== (string) $rbg && '' === (string) $rbg_provider ) : ?>
							<div class="notice notice-warning inline" style="margin:0 0 8px"><p><?php echo esc_html( vawc_t( 'Увага: сервіс remove.bg офіційно закрив свій API 01.12.2026 (помилка API Sunset). Оберіть інший сервіс нижче, вставте новий API-ключ і натисніть «Зберегти».', 'Notice: remove.bg officially shut down its API on Dec 1, 2026 (API Sunset). Select a new provider below, paste a new API key, and click Save.' ) ); ?></p></div>
						<?php endif; ?>
						<select id="va_rbg_provider" name="rbg_provider">
							<?php foreach ( $bg_providers as $pkey => $pinfo ) : ?>
								<option value="<?php echo esc_attr( $pkey ); ?>" <?php selected( $selected_bg_provider, $pkey ); ?>><?php echo esc_html( $pinfo['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php echo esc_html( vawc_t( 'remove.bg вимкнено 01.12.2026. Популярні заміни: poof.bg, cutoutlabs.com, photoroom.com/api, clipdrop.co/apis.', 'remove.bg shut down on Dec 1, 2026. Replacements: poof.bg, cutoutlabs.com, photoroom.com/api, clipdrop.co/apis.' ) ); ?></p>
					</td>
				</tr>
				<tr id="va_rbg_url_row"<?php echo 'custom' === $selected_bg_provider ? '' : ' style="display:none"'; ?>>
					<th><label for="va_rbg_url"><?php echo esc_html( vawc_t( 'Custom API URL (HTTPS)', 'Custom API URL (HTTPS)' ) ); ?></label></th>
					<td><input type="url" id="va_rbg_url" name="rbg_url" value="<?php echo esc_attr( $rbg_url ); ?>" class="regular-text code" placeholder="https://example.com/v1.0/removebg" autocomplete="off">
					<p class="description"><?php echo esc_html( vawc_t( 'Будь-який HTTPS endpoint, сумісний із форматом remove.bg (заголовок X-Api-Key, поле image_file).', 'Any HTTPS endpoint compatible with remove.bg (X-Api-Key header, image_file field).' ) ); ?></p></td>
				</tr>
				<tr>
					<th><label for="va_rbg_api"><?php echo esc_html( vawc_t( 'API-ключ прибирання фону', 'Background removal API Key' ) ); ?></label></th>
					<td><input type="text" id="va_rbg_api" name="rbg_api" value="<?php echo esc_attr( $rbg ); ?>" class="regular-text code" autocomplete="off">
					<p class="description"><?php echo esc_html( vawc_t( 'Для прибирання фону на фото (превʼю працює одразу після вибору режиму). Без ключа вибір фону вимкнено.', 'For background removal on photos (live preview updates right after selecting a mode). Without a key the background picker is disabled.' ) ); ?></p></td>
				</tr>
				<script>
				(function(){
					var sel=document.getElementById('va_rbg_provider'),row=document.getElementById('va_rbg_url_row');
					if(!sel||!row)return;
					sel.addEventListener('change',function(){row.style.display=sel.value==='custom'?'':'none';});
				})();
				</script>
				<?php endif; ?>
				<tr>
					<th><?php echo esc_html( vawc_t( 'Статус нового запису', 'New item status' ) ); ?></th>
					<td><label><input type="checkbox" name="draft" value="1" <?php checked( $draft, '1' ); ?>> <?php echo esc_html( vawc_t( 'Зберігати як чернетку', 'Save as draft' ) ); ?></label></td>
				</tr>
				<tr>
					<th><?php echo esc_html( vawc_t( 'Мова плагіна', 'Plugin language' ) ); ?></th>
					<td><select name="lang">
						<option value="auto" <?php selected( $lang, 'auto' ); ?>><?php echo esc_html( vawc_t( 'Автоматично (українська для uk, англійська для інших)', 'Auto (Ukrainian for uk, English for all other languages)' ) ); ?></option>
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
				<?php if ( $has_pro ) : ?>
				<button type="submit" name="vawc_check_update" value="1" class="button"><?php echo esc_html( vawc_t( 'Перевірити оновлення', 'Check for updates' ) ); ?></button>
				<?php endif; ?>
			</p>
		</form>
		<?php vawc_render_remote_footer( $force_footer ); ?>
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
	$has_rbg = vawc_pro_module_loaded() && '' !== (string) get_option( 'vawc_rbg_api', '' );
	$S = array(
		'mic'           => '🎤 ' . vawc_t( 'ДИКТУВАТИ', 'DICTATE' ),
		'micStop'       => '🛑 ' . vawc_t( 'ЗУПИНИТИ', 'STOP' ),
		'save'          => '➕ ' . ( '1' === get_option( 'vawc_draft', '1' ) ? vawc_t( 'ЗБЕРЕГТИ ЯК ЧЕРНЕТКУ', 'SAVE AS DRAFT' ) : vawc_t( 'ОПУБЛІКУВАТИ', 'PUBLISH' ) ),
		'saving'        => '⏳ ' . vawc_t( 'Зберігаю...', 'Saving...' ),
		'noSpeech'      => vawc_t( 'Ваш браузер не підтримує розпізнавання голосу. Використовуйте Chrome (Android/ПК) через HTTPS.', 'Your browser does not support speech recognition. Use Chrome (Android/PC) over HTTPS.' ),
		'noCam'         => vawc_t( 'Камера недоступна. Можна додати фото з галереї.', 'Camera unavailable. You can add photos from the gallery.' ),
		'listening'     => vawc_t( 'Слухаю…', 'Listening…' ),
		'target'        => vawc_t( 'Диктуєте в поле', 'Dictating into' ),
		'created'       => vawc_t( 'Створено!', 'Created!' ),
		'edit'          => vawc_t( 'Відкрити', 'Open' ),
		'limit'         => vawc_t( 'Безкоштовний ліміт вичерпано.', 'Free limit reached.' ),
		'bgWork'        => vawc_t( 'Прибираю фон', 'Removing background' ),
		'bgFail'        => vawc_t( 'Не вдалося прибрати фон — збережено оригінал', 'Background removal failed — original saved' ),
		'bgOrig'        => vawc_t( 'Оригінал', 'Original' ),
		'bgTrans'       => vawc_t( 'Прозорий', 'Transparent' ),
		'bgWhite'       => vawc_t( 'Білий', 'White' ),
		'bgDone'        => vawc_t( 'Фон оброблено', 'Background updated' ),
		'bgReady'       => vawc_t( 'Превʼю', 'Preview' ),
		'bgErrShort'    => vawc_t( 'Не вдалося обробити фон (залишено оригінал)', 'Background removal failed (kept original)' ),
		'imgLoadErr'    => vawc_t( 'Не вдалося прочитати фото (спробуйте JPG, PNG або WebP).', 'Could not read image (try JPG, PNG or WebP).' ),
		'previewAlt'    => vawc_t( 'Превʼю фото', 'Photo preview' ),
		'removeBtn'     => vawc_t( 'Видалити фото', 'Remove photo' ),
		'importing'     => vawc_t( 'Імпортую…', 'Importing…' ),
		'exporting'     => vawc_t( 'Експортую…', 'Exporting…' ),
		'importDone'    => vawc_t( 'Імпорт завершено', 'Import finished' ),
		'importStopped' => vawc_t( 'Імпорт зупинено користувачем', 'Import stopped by user' ),
		'exportDone'    => vawc_t( 'Експорт завершено', 'Export finished' ),
		'exportStopped' => vawc_t( 'Експорт скасовано', 'Export cancelled' ),
		'created_n'     => vawc_t( 'створено', 'created' ),
		'updated_n'     => vawc_t( 'оновлено', 'updated' ),
		'skipped_n'     => vawc_t( 'пропущено', 'skipped' ),
		'failed_n'      => vawc_t( 'помилок', 'failed' ),
		'pickCsv'       => vawc_t( 'Виберіть CSV-файл', 'Choose a CSV file' ),
		'noCsvRows'     => vawc_t( 'У файлі не знайдено рядків для імпорту.', 'No data rows found in the CSV file.' ),
		'noCsvMapped'   => vawc_t( 'Співставте хоча б одну колонку перед імпортом.', 'Map at least one column before importing.' ),
		'skipCol'       => vawc_t( '— Не імпортувати (пропустити) —', '— Do not import (skip) —' ),
		'autoMatchOk'   => vawc_t( 'Співставлено', 'Matched' ),
		'autoMatchNo'   => vawc_t( 'Не розпізнано', 'Unmatched' ),
		'sampleEmpty'   => vawc_t( 'порожньо у 1-му рядку', 'empty in row 1' ),
		'fileAnalyzed'  => vawc_t( 'Проаналізовано файл', 'Analyzed file' ),
		'rowsCount'     => vawc_t( 'товарів', 'products' ),
		'colsCount'     => vawc_t( 'колонок', 'columns' ),
		'mappedCount'   => vawc_t( 'співставлено', 'mapped' ),
		'delimLabel'    => vawc_t( 'роздільник', 'delimiter' ),
		'processedLbl'  => vawc_t( 'Оброблено', 'Processed' ),
		'exportedLbl'   => vawc_t( 'Експортовано', 'Exported' ),
		'warningsLbl'   => vawc_t( 'Попередження', 'Warnings' ),
		'errorsLbl'     => vawc_t( 'Помилки', 'Errors' ),
		'viewImported'  => vawc_t( 'Перейти до товарів', 'Go to products' ),
		'netErr'        => vawc_t( 'Помилка зʼєднання', 'Connection error' ),
		'remove'        => vawc_t( 'Натисніть, щоб видалити фото', 'Tap to remove photo' ),
		'printTitle'    => vawc_t( 'Інструкція', 'Instruction' ),
	);
	wp_localize_script(
		'vawc-app',
		'VA_CFG',
		array(
			'ajax'        => admin_url( 'admin-ajax.php' ),
			'importedUrl' => admin_url( 'edit.php?post_type=product' ),
			'nonce'      => wp_create_nonce( 'vawc_nonce' ),
			'actions'    => array(
				'save'         => 'vawc_save',
				'bg'           => 'vawc_remove_bg',
				'import'       => 'vawc_import',
				'import_batch' => 'vawc_import_batch',
				'export_batch' => 'vawc_export_batch',
			),
			'attrNames'  => array_map( function ( $a ) { return $a['label']; }, vawc_attr_defs() ),
			'csvTargets' => function_exists( 'vawc_csv_target_defs' ) ? vawc_csv_target_defs() : array(),
			'lang'       => vawc_en() ? 'en-US' : 'uk-UA',
			'hasRbg'     => $has_rbg,
			'fields'     => $fields,
			'tpl'        => vawc_template(),
			'S'          => $S,
		)
	);
} );

function vawc_page_main() {
	if ( ! current_user_can( 'vawc_use' ) ) {
		wp_die( esc_html( vawc_t( 'Доступ заборонено', 'Access denied' ) ) );
	}
	$has_pro = vawc_pro_module_loaded();
	$pro     = vawc_is_pro();
	$draft   = '1' === get_option( 'vawc_draft', '1' );
	$has_rbg = $has_pro && '' !== (string) get_option( 'vawc_rbg_api', '' );
	$exp_url = add_query_arg( array( 'action' => 'vawc_export', 'nonce' => wp_create_nonce( 'vawc_nonce' ) ), admin_url( 'admin-ajax.php' ) );
	?>
	<div class="wrap va-wrap" id="va_app">
		<div class="va-head">
			<h1>🎤 <?php echo esc_html( $has_pro ? 'Voice ADD for WooCommerce PRO' : 'Voice ADD for WooCommerce' ); ?> <sup>v<?php echo esc_html( VAWC_VERSION ); ?></sup></h1>
			<div class="va-head-btns">
				<button type="button" class="button" id="va_go_instr">📖 <?php echo esc_html( vawc_t( 'Інструкція', 'Instructions' ) ); ?></button>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vawc_settings' ) ); ?>">⚙️ <?php echo esc_html( vawc_t( 'Налаштування', 'Settings' ) ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php vawc_render_pro_card( $pro ); ?>
		<video id="va_cam" autoplay playsinline muted></video>
		<div id="va_preview_wrap" class="va-preview" style="display:none">
			<div id="va_preview_stage" class="va-preview-stage">
				<img id="va_preview_img" src="" alt="<?php echo esc_attr( vawc_t( 'Превʼю фото', 'Photo preview' ) ); ?>">
			</div>
			<div id="va_preview_status" class="va-preview-status"></div>
		</div>
		<div id="va_gal" class="va-gal"></div>
		<?php if ( $has_pro ) : ?>
		<div id="va_bg_wrap" class="va-bg" style="display:none">
			<div class="va-bg-title"><?php echo esc_html( vawc_t( 'Фон:', 'Background:' ) ); ?></div>
			<?php if ( $has_rbg ) : ?>
				<div class="va-bg-list" role="radiogroup" aria-label="<?php echo esc_attr( vawc_t( 'Фон', 'Background' ) ); ?>">
					<label class="va-bg-opt is-active">
						<input type="radio" name="va_bg" value="original" checked>
						<span class="va-bg-swatch va-bg-swatch--orig" aria-hidden="true"></span>
						<span class="va-bg-text"><?php echo esc_html( vawc_t( 'Оригінал', 'Original' ) ); ?></span>
					</label>
					<label class="va-bg-opt">
						<input type="radio" name="va_bg" value="transparent">
						<span class="va-bg-swatch va-bg-swatch--trans" aria-hidden="true"></span>
						<span class="va-bg-text"><?php echo esc_html( vawc_t( 'Прозорий', 'Transparent' ) ); ?></span>
					</label>
					<label class="va-bg-opt">
						<input type="radio" name="va_bg" value="ffffff">
						<span class="va-bg-swatch va-bg-swatch--white" aria-hidden="true"></span>
						<span class="va-bg-text"><?php echo esc_html( vawc_t( 'Білий', 'White' ) ); ?></span>
					</label>
				</div>
				<div id="va_bg_note" class="va-bg-note" aria-live="polite"></div>
			<?php else : ?>
				<span class="va-muted"><?php echo esc_html( vawc_t( 'вкажіть ключ прибирання фону в налаштуваннях', 'set the background removal key in settings' ) ); ?></span>
			<?php endif; ?>
		</div>
		<?php endif; ?>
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
			<h2>📥 <?php echo esc_html( vawc_t( 'Імпорт / експорт CSV (без ліміту на великі обʼєми)', 'CSV import / export (chunked for large volumes)' ) ); ?></h2>
			<p class="va-muted"><?php echo esc_html( vawc_t( 'Експортуйте CSV з ID, Артикулом та Користувачем, проаналізуйте та підставте колонки перед імпортом. Пакетна обробка працює без ліміту рядків і таймаутів PHP, показуючи точний прогрес.', 'Export CSV with ID, SKU and User, analyze and map columns before importing. Chunked processing runs without row limits or PHP timeouts and displays live progress.' ) ); ?></p>
			<?php $vawc_upload_folders = function_exists( 'vawc_upload_folders' ) ? vawc_upload_folders() : array(); ?>
			<div class="va-csv-opts">
				<div class="va-csv-modes">
					<strong><?php echo esc_html( vawc_t( 'Режим імпорту:', 'Import mode:' ) ); ?></strong>
					<label><input type="radio" name="va_csv_mode" value="create" checked> <?php echo esc_html( vawc_t( 'Додати як нові', 'Add as new' ) ); ?></label>
					<label><input type="radio" name="va_csv_mode" value="id"> <?php echo esc_html( vawc_t( 'Оновити за ID', 'Update by ID' ) ); ?></label>
					<label><input type="radio" name="va_csv_mode" value="sku"> <?php echo esc_html( vawc_t( 'Оновити за Артикулом (SKU)', 'Update by SKU' ) ); ?></label>
				</div>
				<div class="va-csv-img-opts">
					<div class="va-csv-img-row">
						<label for="va_csv_img_folder"><strong>📁 <?php echo esc_html( vawc_t( 'Папка для фото (uploads):', 'Photo folder (uploads):' ) ); ?></strong></label>
						<select id="va_csv_img_folder">
							<option value=""><?php echo esc_html( vawc_t( '— Стандартно (за URL / коренем uploads) —', '— Default (by URL / uploads root) —' ) ); ?></option>
							<?php foreach ( $vawc_upload_folders as $uf ) : ?>
								<option value="<?php echo esc_attr( $uf ); ?>">wp-content/uploads/<?php echo esc_html( $uf ); ?>/</option>
							<?php endforeach; ?>
							<option value="__custom__"><?php echo esc_html( vawc_t( 'Інша папка (ввести вручну)…', 'Other folder (enter manually)…' ) ); ?></option>
						</select>
						<input type="text" id="va_csv_img_folder_custom" class="regular-text" placeholder="books" style="display:none">
					</div>
					<div class="va-csv-img-row">
						<label><input type="checkbox" id="va_csv_no_thumbs" checked> <?php echo esc_html( vawc_t( 'Не створювати дублікати та нарізки розмірів (залишати 1 оригінал на диску)', 'Do not create duplicates or thumbnail crops (keep 1 original file on disk)' ) ); ?></label>
					</div>
				</div>
				<div id="va_csv_missing_wrap" class="va-csv-missing" style="display:none">
					<label><input type="checkbox" id="va_csv_create_missing" checked> <?php echo esc_html( vawc_t( 'Якщо запис не знайдено — додати як новий товар', 'If product is not found — add as a new product' ) ); ?></label>
				</div>
			</div>
			<div class="va-row">
				<input type="file" id="va_csv_file" accept=".csv,text/csv">
				<button type="button" id="va_analyze" class="button" style="display:none">🔍 <?php echo esc_html( vawc_t( 'Аналіз полів', 'Analyze fields' ) ); ?></button>
				<button type="button" id="va_import" class="va-btn va-blue">📥 <?php echo esc_html( vawc_t( 'Імпортувати CSV', 'Import CSV' ) ); ?></button>
				<button type="button" id="va_import_stop" class="button" style="display:none">🛑 <?php echo esc_html( vawc_t( 'Зупинити', 'Stop' ) ); ?></button>
			</div>
			<div id="va_csv_prog_wrap" class="va-prog-wrap" style="display:none">
				<div class="va-prog-bar-bg">
					<div id="va_csv_prog_bar" class="va-prog-bar" style="width:0%"></div>
				</div>
				<div class="va-prog-foot">
					<div id="va_csv_prog_text" class="va-prog-text"></div>
					<a id="va_csv_view_imported" class="button button-primary" href="#" target="_blank" rel="noopener" style="display:none"></a>
				</div>
			</div>
			<div id="va_csv_msg" class="va-msg"></div>
			<div id="va_csv_map_wrap" class="va-csv-map" style="display:none">
				<div class="va-csv-map__head">
					<div id="va_csv_summary" class="va-csv-map__summary"></div>
					<div class="va-csv-map__actions">
						<button type="button" id="va_csv_automatch" class="button button-small">✨ <?php echo esc_html( vawc_t( 'Автопідбір полів', 'Auto-match fields' ) ); ?></button>
						<button type="button" id="va_csv_skip_unknown" class="button button-small"><?php echo esc_html( vawc_t( 'Пропустити невідомі', 'Skip unknown' ) ); ?></button>
					</div>
				</div>
				<p class="va-muted" style="margin:6px 0 8px"><?php echo esc_html( vawc_t( 'Перевірте або змініть відповідність колонок файлу полям плагіна/WooCommerce (наприклад, «Ціна» → «Атрибут Ціна» або «Ціна», «Автор книги» → «Атрибут Автор книги», «Користувач» → привʼязка до WP-користувача):', 'Verify or adjust how CSV columns map to plugin/WooCommerce fields (e.g., “Price” → “Attribute Price” or “Price”, “Book author” → “Attribute Book author”, “User” → WP post author binding):' ) ); ?></p>
				<div class="va-csv-map__scroll">
					<table class="va-table">
						<thead>
							<tr>
								<th><?php echo esc_html( vawc_t( 'Колонка у файлі', 'CSV column' ) ); ?></th>
								<th><?php echo esc_html( vawc_t( 'Приклад (рядок 1)', 'Sample (row 1)' ) ); ?></th>
								<th><?php echo esc_html( vawc_t( 'Поле в базі / плагіні', 'Target field in DB / plugin' ) ); ?></th>
								<th><?php echo esc_html( vawc_t( 'Статус', 'Status' ) ); ?></th>
							</tr>
						</thead>
						<tbody id="va_csv_map_body"></tbody>
					</table>
				</div>
			</div>
			<p class="va-csv-exports">
				<a class="button" href="<?php echo esc_url( $exp_url . '&tpl=1' ); ?>">⬇️ <?php echo esc_html( vawc_t( 'Шаблон CSV', 'CSV template' ) ); ?></a>
				<button type="button" id="va_exp_semi" class="button va-exp-btn" data-sep=";">📤 <?php echo esc_html( vawc_t( 'Експорт (Excel «;»)', 'Export (Excel “;”)' ) ); ?></button>
				<button type="button" id="va_exp_comma" class="button va-exp-btn" data-sep=",">📤 <?php echo esc_html( vawc_t( 'Експорт («,»)', 'Export (“,”)' ) ); ?></button>
				<button type="button" id="va_exp_stop" class="button" style="display:none">🛑 <?php echo esc_html( vawc_t( 'Скасувати експорт', 'Cancel export' ) ); ?></button>
			</p>
			<div id="va_exp_prog_wrap" class="va-prog-wrap" style="display:none">
				<div class="va-prog-bar-bg">
					<div id="va_exp_prog_bar" class="va-prog-bar va-prog-bar--exp" style="width:0%"></div>
				</div>
				<div id="va_exp_prog_text" class="va-prog-text"></div>
			</div>
		</div>

		<div id="va_instr" class="va-instr-wrap">
			<h2>📖 <?php echo esc_html( vawc_t( 'Інструкції', 'Instructions' ) ); ?></h2>
			<?php vawc_render_instructions(); ?>
		</div>
		<?php vawc_render_remote_footer( false ); ?>
	</div>
	<?php
}

/* ====================================================================== */
/* 10. ІНСТРУКЦІЇ                                                         */
/* ====================================================================== */
function vawc_instr_open( $id, $title ) {
	echo '<section class="va-instr" id="' . esc_attr( $id ) . '"><div class="va-instr-head"><h3>' . esc_html( $title ) . '</h3>';
	echo '<button type="button" class="button va-print" data-target="' . esc_attr( $id ) . '">🖨️ ' . esc_html( vawc_t( 'Роздрукувати', 'Print' ) ) . '</button></div><div class="va-instr-body">';
}
function vawc_instr_close() { echo '</div></section>'; }

function vawc_render_instructions() {
	vawc_instr_open( 'va_i_how', vawc_t( '1. Як диктувати', '1. How to dictate' ) );
	echo '<ol>';
	echo '<li>' . esc_html( vawc_t( 'Натисніть «ДИКТУВАТИ» і дозвольте мікрофон (потрібен HTTPS і браузер Chrome).', 'Press “DICTATE” and allow the microphone (HTTPS and Chrome are required).' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Скажіть слово-маяк, наприклад «Назва». Курсор одразу з’явиться в цьому рядку після двокрапки.', 'Say a beacon word, e.g. “Name”. The cursor jumps to that line right after the colon.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Скажіть значення — воно запишеться саме в цей рядок (напр. «холодильник Samsung»).', 'Say the value — it is written into that line (e.g. “Samsung refrigerator”).' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Скажіть наступний маяк — курсор перейде далі. Якщо повторити маяк, старе значення замінюється новим.', 'Say the next beacon — the cursor moves on. Repeating a beacon replaces the old value.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Для списків (категорії, мітки) говоріть значення з паузами або кажіть «кома».', 'For lists (categories, tags) speak values with pauses or say “comma”.' ) ) . '</li>';
	echo '<li><b>' . esc_html( vawc_t( 'Атрибути:', 'Attributes:' ) ) . '</b> ' . esc_html( vawc_t( 'у вікні лише маяк «Атрибут». Кажіть: «Атрибут колір значення червоний значення жовтий Атрибут стан значення новий» — плагін сам створить рядки «Атрибут Колір: червоний, жовтий» та «Атрибут Стан: новий».', 'the window holds only the “Attribute” beacon. Say: “Attribute color value red value yellow Attribute condition value new” — the plugin creates the lines “Attribute Color: red, yellow” and “Attribute Condition: new”.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Текст у полі можна виправляти вручну в будь-який момент.', 'You can edit the text by hand at any moment.' ) ) . '</li>';
	echo '</ol>';
	echo '<p><strong>' . esc_html( vawc_t( 'Приклад:', 'Example:' ) ) . '</strong> ' . esc_html( vawc_t( '«Назва» → «Футболка» → «Ціна» → «400» → «Категорія» → «Одяг» → «Опис» → «бавовна»', '“Name” → “T-shirt” → “Price” → “400” → “Category” → “Clothes” → “Description” → “cotton”' ) ) . '</p>';
	vawc_instr_close();

	vawc_instr_open( 'va_i_fields', vawc_t( '2. Маяки (поля)', '2. Beacons (fields)' ) );
	echo '<table class="va-table"><thead><tr><th>' . esc_html( vawc_t( 'Скажіть', 'Say' ) ) . '</th><th>' . esc_html( vawc_t( 'Що записується', 'What is saved' ) ) . '</th><th>' . esc_html( vawc_t( 'Приклад значення', 'Example value' ) ) . '</th></tr></thead><tbody>';
	foreach ( vawc_fields() as $d ) {
		$ex   = isset( $d['ex'] ) ? ( vawc_en() ? $d['ex'][1] : $d['ex'][0] ) : '';
		$desc = isset( $d['desc'] ) ? ( vawc_en() ? $d['desc'][1] : $d['desc'][0] ) : '';
		echo '<tr><td><b>' . esc_html( vawc_label( $d ) ) . '</b></td><td>' . esc_html( $desc ) . '</td><td class="va-muted">' . esc_html( $ex ) . '</td></tr>';
	}
	echo '</tbody></table>';
	vawc_instr_close();

	foreach ( vawc_extra_instructions() as $blk ) {
		vawc_instr_open( $blk['id'], $blk['title'] );
		echo $blk['html']; // phpcs:ignore
		vawc_instr_close();
	}

	vawc_instr_open( 'va_i_csv', vawc_t( 'Імпорт та експорт CSV', 'CSV import and export' ) );
	$cols = vawc_csv_columns();
	echo '<p>' . esc_html( vawc_t( 'Перший рядок — назви колонок. Після вибору файлу відкривається аналізатор полів для точного зіставлення. Підтримуються такі колонки (регістр не важливий):', 'The first row holds column names. After picking a file, the field analyzer opens for exact column mapping. Supported columns (case-insensitive):' ) ) . '</p>';
	echo '<p><code>' . esc_html( implode( ' ; ', array_map( function ( $c ) { return $c[0]; }, $cols ) ) ) . '</code></p>';
	echo '<p>' . esc_html( vawc_t( 'Кілька значень (категорії, мітки, значення атрибутів) розділяйте комою. Колонка «Користувач» привʼязує товар до існуючого WP-користувача (за логіном, email, ID або імʼям) і не перетинається з атрибутами на кшталт «Автор книги». Колонка Images — посилання на фото через кому.', 'Separate multiple values (categories, tags, attribute values) with commas. The “User” column binds the product to an existing WP user (by login, email, ID or display name) and stays separate from attributes like “Book author”. The Images column holds photo URLs separated by commas.' ) ) . '</p>';
	vawc_instr_close();

	if ( vawc_pro_module_loaded() ) {
		vawc_instr_open( 'va_i_bg', vawc_t( 'Фото та прибирання фону', 'Photos and background removal' ) );
		echo '<ul><li>' . esc_html( vawc_t( 'Кнопка «ФОТО» знімає з камери, «З ГАЛЕРЕЇ» — додає готові фото. Натисніть на мініатюру, щоб видалити.', '“PHOTO” shoots from the camera, “GALLERY” adds existing photos. Tap a thumbnail to delete it.' ) ) . '</li>';
		echo '<li>' . esc_html( vawc_t( 'Фон: «Оригінал» — без змін; «Прозорий» — PNG без фону; «Білий» — чисто білий фон (ключ у налаштуваннях).', 'Background: “Original” — unchanged; “Transparent” — PNG with no background; “White” — plain white (key in settings).' ) ) . '</li>';
		echo '<li>' . esc_html( vawc_t( 'Перше фото стає головним.', 'The first photo becomes the main one.' ) ) . '</li></ul>';
		vawc_instr_close();
	}
}

/* ====================================================================== */
/* 11. AJAX & ПАКЕТНИЙ CSV                                                */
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
		wp_send_json_error( vawc_t( 'Безкоштовний ліміт вичерпано.', 'Free limit reached.' ) );
	}
	$raw  = sanitize_textarea_field( wp_unslash( isset( $_POST['text'] ) ? $_POST['text'] : '' ) );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$imgs = json_decode( wp_unslash( isset( $_POST['images'] ) ? $_POST['images'] : '[]' ), true );
	$imgs = is_array( $imgs ) ? $imgs : array();
	$res  = vawc_create_item( vawc_parse_text( $raw ), $imgs, array() );
	if ( is_wp_error( $res ) ) {
		wp_send_json_error( $res->get_error_message() );
	}
	if ( ! vawc_is_pro() ) {
		vawc_inc( 1 );
	}
	$res['left'] = vawc_is_pro() ? -1 : vawc_remaining();
	wp_send_json_success( $res );
} );

/* ---------- CSV ---------- */
function vawc_csv_header_map( array $header ) {
	$map   = vawc_field_map();
	$extra = vawc_csv_extra_aliases();
	$out   = array();
	foreach ( $header as $i => $h ) {
		$raw_header = trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) );
		if ( preg_match( '/^meta:([A-Za-z0-9_\-]+)$/i', $raw_header, $custom_meta ) ) { $out[ $i ] = 'meta:' . sanitize_key( $custom_meta[1] ); continue; }
		$n = vawc_norm( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) );
		$seo_aliases = array(
			'seo title' => 'seo_title', 'seo_title' => 'seo_title', 'rank math title' => 'seo_title', 'yoast title' => 'seo_title',
			'seo description' => 'seo_description', 'seo_description' => 'seo_description', 'meta description' => 'seo_description', 'rank math description' => 'seo_description', 'yoast description' => 'seo_description',
			'focus keyword' => 'focus_keyword', 'focus_keyword' => 'focus_keyword', 'rank math focus keyword' => 'focus_keyword', 'yoast focus keyword' => 'focus_keyword',
			'image alt' => 'image_alt', 'alt text' => 'image_alt', 'alt' => 'image_alt',
			'image title' => 'image_title', 'image caption' => 'image_caption', 'image description' => 'image_description',
		);
		if ( isset( $seo_aliases[ $n ] ) ) { $out[ $i ] = $seo_aliases[ $n ]; continue; }
		if ( isset( $extra[ $n ] ) ) {
			$out[ $i ] = $extra[ $n ];
		} elseif ( isset( $map[ $n ] ) ) {
			$out[ $i ] = $map[ $n ];
		}
	}
	return $out;
}

/** Пакетна обробка вже підставлених рядків CSV (підтримує довільний розмір каталогу). */
function vawc_import_mapped_rows( array $mapped_rows, $opts = array() ) {
	$mode           = isset( $opts['mode'] ) && in_array( $opts['mode'], array( 'create', 'id', 'sku' ), true ) ? $opts['mode'] : 'create';
	$create_missing = ! isset( $opts['create_missing'] ) || (bool) $opts['create_missing'];
	$row_offset     = isset( $opts['row_offset'] ) ? max( 0, (int) $opts['row_offset'] ) : 0;
	$img_opts       = array(
		'folder'    => isset( $opts['img_folder'] ) && function_exists( 'vawc_sanitize_upload_folder' ) ? vawc_sanitize_upload_folder( $opts['img_folder'] ) : '',
		'no_thumbs' => ! isset( $opts['no_thumbs'] ) || (bool) $opts['no_thumbs'],
	);

	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		@wp_raise_memory_limit( 'admin' );
	}
	@set_time_limit( 0 );

	$defer_terms = function_exists( 'wp_defer_term_counting' );
	if ( $defer_terms ) {
		wp_defer_term_counting( true );
	}

	$created      = 0;
	$updated      = 0;
	$skipped      = 0;
	$failed       = 0;
	$processed    = 0;
	$imported_ids = array();
	$errors       = array();
	$warnings     = array();
	$stopped      = false;

	try {
		foreach ( $mapped_rows as $idx => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$row_num   = $row_offset + $idx + 1;
			$processed++;
			$data      = array();
			$urls      = array();
			foreach ( $item as $key => $val ) {
				$key = (string) $key;
				if ( '' === $key ) {
					continue;
				}
				$v = trim( (string) $val );
				if ( '' === $v ) {
					continue;
				}
				if ( '__images' === $key ) {
					$urls = array_merge( $urls, array_filter( array_map( 'trim', preg_split( '/[\r\n,;|]+/u', $v ) ) ) );
				} else {
					$data[ $key ] = $v;
				}
			}
			if ( empty( $data ) && empty( $urls ) ) {
				$skipped++;
				continue;
			}

			$target_id = 0;
			if ( 'id' === $mode && ! empty( $data['__id'] ) ) {
				$cand_id = absint( $data['__id'] );
				if ( $cand_id > 0 && 'product' === get_post_type( $cand_id ) && 'trash' !== get_post_status( $cand_id ) ) {
					$target_id = $cand_id;
				}
			} elseif ( 'sku' === $mode && ! empty( $data['sku'] ) ) {
				$target_id = vawc_find_product_by_sku( $data['sku'] );
			}

			if ( $target_id > 0 && function_exists( 'vawc_update_item' ) ) {
				$res = vawc_update_item( $target_id, array( 'data' => $data, 'rep' => array(), 'custom' => array() ), $urls, $img_opts );
				if ( is_wp_error( $res ) ) {
					$failed++;
					if ( count( $errors ) < 20 ) {
						$errors[] = '#' . $row_num . ': ' . $res->get_error_message();
					}
					continue;
				}
				$updated++;
				$imported_ids[] = (int) $target_id;
				if ( ! empty( $res['warnings'] ) ) {
					foreach ( (array) $res['warnings'] as $w ) {
						if ( count( $warnings ) < 20 ) {
							$warnings[] = '#' . $row_num . ': ' . $w;
						}
					}
				}
				continue;
			}

			if ( 'create' !== $mode && ! $create_missing ) {
				$skipped++;
				if ( count( $errors ) < 20 ) {
					$errors[] = '#' . $row_num . ': ' . ( 'id' === $mode
						? vawc_t( 'ID не знайдено — рядок пропущено', 'ID not found — row skipped' )
						: vawc_t( 'Артикул не знайдено — рядок пропущено', 'SKU not found — row skipped' ) );
				}
				continue;
			}

			if ( ! vawc_can_create( 1 ) ) {
				$stopped = true;
				break;
			}
			$res = vawc_create_item( array( 'data' => $data, 'rep' => array(), 'custom' => array() ), array(), $urls, $img_opts );
			if ( is_wp_error( $res ) ) {
				$failed++;
				if ( count( $errors ) < 20 ) {
					$errors[] = '#' . $row_num . ': ' . $res->get_error_message();
				}
				continue;
			}
			$created++;
			if ( ! empty( $res['id'] ) ) {
				$imported_ids[] = (int) $res['id'];
			}
			if ( ! empty( $res['warnings'] ) ) {
				foreach ( (array) $res['warnings'] as $w ) {
					if ( count( $warnings ) < 20 ) {
						$warnings[] = '#' . $row_num . ': ' . $w;
					}
				}
			}
			if ( ! vawc_is_pro() ) {
				vawc_inc( 1 );
			}
		}
	} finally {
		if ( $defer_terms ) {
			wp_defer_term_counting( false );
		}
	}

	return array(
		'processed' => $processed,
		'created'   => $created,
		'updated'   => $updated,
		'skipped'   => $skipped,
		'failed'    => $failed,
		'ids'       => array_values( array_unique( array_filter( array_map( 'absint', $imported_ids ) ) ) ),
		'warnings'  => $warnings,
		'errors'    => $errors,
		'stopped'   => $stopped,
		'left'      => vawc_is_pro() ? -1 : vawc_remaining(),
	);
}

/** Імпорт із вже прочитаного тексту CSV (ліміт збільшено до 100 000 рядків). */
function vawc_import_csv_text( $content, $opts = array() ) {
	$content = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $content );
	if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $content, 'UTF-8' ) ) {
		$content = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $content, 'UTF-8', 'Windows-1251' ) : ( function_exists( 'iconv' ) ? iconv( 'Windows-1251', 'UTF-8//IGNORE', $content ) : $content );
	}
	$first = strtok( $content, "\n" );
	$delim = ( substr_count( (string) $first, ';' ) >= substr_count( (string) $first, ',' ) ) ? ';' : ',';
	$fh = fopen( 'php://temp', 'r+' );
	fwrite( $fh, $content );
	rewind( $fh );
	$header = fgetcsv( $fh, 0, $delim );
	if ( ! $header ) {
		fclose( $fh );
		return new WP_Error( 'empty', vawc_t( 'Порожній файл', 'Empty file' ) );
	}
	$hmap = ! empty( $opts['column_map'] ) && is_array( $opts['column_map'] )
		? $opts['column_map']
		: vawc_csv_header_map( $header );
	if ( ! $hmap ) {
		fclose( $fh );
		return new WP_Error( 'cols', vawc_t( 'Не знайдено відомих колонок. Завантажте шаблон CSV.', 'No known columns found. Download the CSV template.' ) );
	}
	$mapped_rows = array();
	$max_rows    = 100000;
	while ( ( $row = fgetcsv( $fh, 0, $delim ) ) !== false && count( $mapped_rows ) < $max_rows ) {
		if ( 1 === count( $row ) && '' === trim( (string) $row[0] ) ) {
			continue;
		}
		$item = array();
		foreach ( $hmap as $i => $key ) {
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}
			$v = isset( $row[ $i ] ) ? trim( (string) $row[ $i ] ) : '';
			if ( '' !== $v ) {
				$item[ $key ] = isset( $item[ $key ] ) && '__images' === $key ? ( $item[ $key ] . ',' . $v ) : $v;
			}
		}
		$mapped_rows[] = $item;
	}
	fclose( $fh );
	return vawc_import_mapped_rows( $mapped_rows, $opts );
}

add_action( 'wp_ajax_vawc_import_batch', function () {
	vawc_ajax_guard();
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$raw_rows = wp_unslash( isset( $_POST['rows'] ) ? $_POST['rows'] : '[]' );
	$rows     = is_string( $raw_rows ) ? json_decode( $raw_rows, true ) : array();
	if ( ! is_array( $rows ) ) {
		wp_send_json_error( vawc_t( 'Некоректний пакет рядків CSV.', 'Invalid CSV batch payload.' ) );
	}
	$mode           = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'create';
	$create_missing = ! isset( $_POST['create_missing'] ) || '0' !== (string) wp_unslash( $_POST['create_missing'] );
	$row_offset     = isset( $_POST['row_offset'] ) ? absint( $_POST['row_offset'] ) : 0;
	$token          = isset( $_POST['import_token'] ) ? preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) wp_unslash( $_POST['import_token'] ) ) : '';
	$img_folder     = isset( $_POST['img_folder'] ) ? sanitize_text_field( wp_unslash( $_POST['img_folder'] ) ) : '';
	$no_thumbs      = ! isset( $_POST['no_thumbs'] ) || '0' !== (string) wp_unslash( $_POST['no_thumbs'] );
	$res = vawc_import_mapped_rows( $rows, array(
		'mode'           => $mode,
		'create_missing' => $create_missing,
		'row_offset'     => $row_offset,
		'img_folder'     => $img_folder,
		'no_thumbs'      => $no_thumbs,
	) );
	if ( is_wp_error( $res ) ) {
		wp_send_json_error( $res->get_error_message() );
	}
	if ( '' !== $token && ! empty( $res['ids'] ) ) {
		$tkey = 'vawc_imp_' . get_current_user_id() . '_' . substr( $token, 0, 32 );
		$prev = get_transient( $tkey );
		$all  = array_values( array_unique( array_merge( is_array( $prev ) ? $prev : array(), $res['ids'] ) ) );
		set_transient( $tkey, $all, 12 * HOUR_IN_SECONDS );
	}
	wp_send_json_success( $res );
} );

add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || empty( $_GET['vawc_imp'] ) ) {
		return;
	}
	if ( 'product' !== $q->get( 'post_type' ) ) {
		return;
	}
	$token = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) wp_unslash( $_GET['vawc_imp'] ) );
	$ids   = $token ? get_transient( 'vawc_imp_' . get_current_user_id() . '_' . substr( $token, 0, 32 ) ) : false;
	if ( is_array( $ids ) && ! empty( $ids ) ) {
		$q->set( 'post__in', array_map( 'absint', $ids ) );
		$q->set( 'orderby', 'post__in' );
	} else {
		$q->set( 'post__in', array( 0 ) );
	}
} );

add_action( 'admin_notices', function () {
	if ( empty( $_GET['vawc_imp'] ) || ! function_exists( 'get_current_screen' ) ) {
		return;
	}
	$scr = get_current_screen();
	if ( ! $scr || 'edit-product' !== $scr->id ) {
		return;
	}
	$token = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) wp_unslash( $_GET['vawc_imp'] ) );
	$ids   = $token ? get_transient( 'vawc_imp_' . get_current_user_id() . '_' . substr( $token, 0, 32 ) ) : false;
	$cnt   = is_array( $ids ) ? count( $ids ) : 0;
	$all_u = admin_url( 'edit.php?post_type=product' );
	echo '<div class="notice notice-info is-dismissible"><p>';
	echo esc_html( sprintf( vawc_t( 'Показано лише щойно імпортовані товари (%d шт.).', 'Showing only newly imported products (%d items).' ), $cnt ) );
	echo ' <a class="button button-small" href="' . esc_url( $all_u ) . '">' . esc_html( vawc_t( 'Показати всі товари', 'Show all products' ) ) . '</a>';
	echo '</p></div>';
} );

add_action( 'wp_ajax_vawc_import', function () {
	vawc_ajax_guard();
	if ( empty( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) {
		wp_send_json_error( vawc_t( 'Файл не отримано', 'No file received' ) );
	}
	if ( ! preg_match( '/\.csv$/i', (string) $_FILES['file']['name'] ) || (int) $_FILES['file']['size'] > 128 * MB_IN_BYTES ) {
		wp_send_json_error( vawc_t( 'Потрібен файл .csv до 128 МБ', 'A .csv file up to 128 MB is required' ) );
	}
	$mode           = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'create';
	$create_missing = ! isset( $_POST['create_missing'] ) || '0' !== (string) wp_unslash( $_POST['create_missing'] );
	$res            = vawc_import_csv_text( file_get_contents( $_FILES['file']['tmp_name'] ), array(
		'mode'           => $mode,
		'create_missing' => $create_missing,
	) );
	if ( is_wp_error( $res ) ) {
		wp_send_json_error( $res->get_error_message() );
	}
	wp_send_json_success( $res );
} );

add_action( 'wp_ajax_vawc_export_batch', function () {
	vawc_ajax_guard();
	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		@wp_raise_memory_limit( 'admin' );
	}
	@set_time_limit( 0 );
	$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
	$limit  = isset( $_POST['limit'] ) ? min( 500, max( 10, absint( $_POST['limit'] ) ) ) : 200;
	$cols   = vawc_csv_columns();
	$total  = vawc_count_export_products();
	$rows   = vawc_csv_export_rows( $cols, $limit, $offset );
	$cnt    = count( $rows );
	$next   = $offset + $cnt;
	wp_send_json_success( array(
		'headers'     => 0 === $offset ? array_map( function ( $c ) { return $c[0]; }, $cols ) : array(),
		'rows'        => $rows,
		'total'       => $total,
		'count'       => $cnt,
		'next_offset' => $next,
		'has_more'    => $cnt === $limit && $next < $total,
	) );
} );

add_action( 'wp_ajax_vawc_export', function () {
	if ( ! check_ajax_referer( 'vawc_nonce', 'nonce', false ) || ! current_user_can( 'vawc_use' ) ) {
		wp_die( 'Forbidden', 403 );
	}
	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		@wp_raise_memory_limit( 'admin' );
	}
	@set_time_limit( 0 );
	$sep  = ( isset( $_GET['sep'] ) && 'comma' === $_GET['sep'] ) ? ',' : ';';
	$tpl  = ! empty( $_GET['tpl'] );
	$cols = vawc_csv_columns();
	while ( ob_get_level() > 0 ) {
		@ob_end_clean();
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="voice-add-woocommerce-' . ( $tpl ? 'template' : 'export' ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );
	fputcsv( $out, array_map( function ( $c ) { return $c[0]; }, $cols ), $sep );
	foreach ( $tpl ? vawc_csv_example_rows( $cols ) : vawc_csv_export_rows( $cols, -1, 0 ) as $r ) {
		fputcsv( $out, $r, $sep );
	}
	fclose( $out );
	exit;
} );
