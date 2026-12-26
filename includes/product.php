<?php
/**
 * Voice ADD for WooCommerce — частина, що працює з товарами WooCommerce.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function vawc_role_caps() {
	return array(
		'read'                    => true,
		'upload_files'            => true,
		'edit_products'           => true,
		'publish_products'        => true,
		'edit_published_products' => true,
		'read_private_products'   => true,
		'manage_product_terms'    => true,
		'edit_product_terms'      => true,
		'assign_product_terms'    => true,
	);
}

add_action( 'admin_notices', function () {
	if ( ! class_exists( 'WooCommerce' ) && current_user_can( 'manage_options' ) ) {
		echo '<div class="notice notice-error"><p><strong>Voice ADD for WooCommerce:</strong> ' . esc_html( vawc_t( 'потрібен активний плагін WooCommerce.', 'the WooCommerce plugin must be active.' ) ) . '</p></div>';
	}
} );

function vawc_truthy( $v ) {
	return in_array( vawc_norm( $v ), array( 'так', 'yes', 'y', '1', 'true', 'да', 'ага', 'ок', 'ok', 'plus', 'плюс' ), true );
}

/* ---------------------------- ПОЛЯ ---------------------------- */
function vawc_base_fields() {
	return array(
		array( 'key' => 'name', 'ua' => 'Назва', 'en' => 'Name', 'aliases' => array( 'название', 'title', 'product name', 'назва товару' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( 'Холодильник Samsung', 'Samsung refrigerator' ), 'desc' => array( 'Назва товару', 'Product name' ) ),
		array( 'key' => 'brand', 'ua' => 'Бренд', 'en' => 'Brand', 'aliases' => array( 'виробник', 'brands' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( 'Samsung', 'Samsung' ), 'desc' => array( 'Бренд / виробник', 'Brand / manufacturer' ) ),
		array( 'key' => 'price', 'ua' => 'Ціна', 'en' => 'Price', 'aliases' => array( 'цена', 'regular price', 'ціна товару' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( '15000', '150' ), 'desc' => array( 'Звичайна ціна', 'Regular price' ) ),
		array( 'key' => 'sale', 'ua' => 'Акція', 'en' => 'Sale', 'aliases' => array( 'знижка', 'акційна ціна', 'sale price', 'discount' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( '13500', '120' ), 'desc' => array( 'Акційна ціна', 'Sale price' ) ),
		array( 'key' => 'sku', 'ua' => 'Артикул', 'en' => 'SKU', 'aliases' => array( 'код товару', 'артікул' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( 'SM-RF-001', 'SM-RF-001' ), 'desc' => array( 'Унікальний артикул', 'Unique SKU' ) ),
		array( 'key' => 'stock', 'ua' => 'Кількість', 'en' => 'Stock', 'aliases' => array( 'запас', 'залишок', 'quantity', 'qty', 'в наявності' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( '5', '5' ), 'desc' => array( 'Залишок на складі', 'Stock quantity' ) ),
		array( 'key' => 'weight', 'ua' => 'Вага', 'en' => 'Weight', 'aliases' => array( 'weight kg' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( '65', '65' ), 'desc' => array( 'Вага (одиниці з налаштувань WooCommerce)', 'Weight (units from WooCommerce settings)' ) ),
		array( 'key' => 'category', 'ua' => 'Категорія', 'en' => 'Category', 'aliases' => array( 'категорії', 'categories', 'категория' ), 'kind' => 'list', 'join' => ', ', 'tpl' => true,
			'ex' => array( 'Побутова техніка > Холодильники', 'Appliances > Refrigerators' ), 'desc' => array( 'Категорія (вкладену записуйте через «>»; кілька — через кому)', 'Category (nested with “>”; several separated by commas)' ) ),
		array( 'key' => 'tags', 'ua' => 'Мітки', 'en' => 'Tags', 'aliases' => array( 'мітка', 'теги', 'тег', 'tag' ), 'kind' => 'list', 'join' => ', ', 'tpl' => true,
			'ex' => array( 'новинка, хіт', 'new, hit' ), 'desc' => array( 'Мітки через кому', 'Tags separated by commas' ) ),
		array( 'key' => 'description', 'ua' => 'Опис', 'en' => 'Description', 'aliases' => array( 'описание', 'description text' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( 'Двокамерний, No Frost', 'Double door, No Frost' ), 'desc' => array( 'Опис товару', 'Product description' ) ),
		array( 'key' => 'attribute', 'ua' => 'Атрибут', 'en' => 'Attribute', 'aliases' => array( 'атрибути', 'attributes' ), 'kind' => 'attr', 'tpl' => true,
			'ex' => array( 'Атрибут колір значення червоний значення жовтий', 'Attribute color value red value yellow' ), 'desc' => array( 'Скажіть «Атрибут», назву, слово «значення» і значення; можна повторювати', 'Say “Attribute”, the name, the word “value” and the value; repeatable' ) ),
		array( 'key' => 'variations', 'ua' => 'Варіації', 'en' => 'Variations', 'aliases' => array( 'варіативний', 'варіативний товар', 'variable', 'variable product' ), 'kind' => 'text', 'tpl' => true,
			'ex' => array( 'так', 'yes' ), 'desc' => array( 'Скажіть «так» — створить усі комбінації атрибутів як варіативний товар', 'Say “yes” — creates all attribute combinations as a variable product' ) ),
		array( 'key' => 'variation', 'ua' => 'Варіація', 'en' => 'Variation', 'aliases' => array( 'варіанти', 'варіант' ), 'kind' => 'repeat', 'tpl' => false,
			'ex' => array( 'червоний M ціна 300 кількість 4', 'red M price 300 quantity 4' ), 'desc' => array( 'Окрема комбінація: назвіть значення атрибутів, «ціна …», «кількість …» (можна повторювати)', 'One combination: name the attribute values, “price …”, “quantity …” (repeatable)' ) ),
	);
}

function vawc_dynamic_fields() {
	return array(); // атрибути диктуються єдиним маяком «Атрибут»
}

/** Глобальні атрибути WooCommerce. */
function vawc_attr_defs() {
	$out = array();
	if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
		foreach ( (array) wc_get_attribute_taxonomies() as $a ) {
			$out[] = array( 'key' => 'attr:' . $a->attribute_name, 'slug' => $a->attribute_name, 'label' => $a->attribute_label );
		}
	}
	return $out;
}

/* ---------------------------- ІНСТРУКЦІЇ ---------------------------- */
function vawc_extra_instructions() {
	$blocks = array();

	// Атрибути магазину
	ob_start();
	$attrs = function_exists( 'wc_get_attribute_taxonomies' ) ? (array) wc_get_attribute_taxonomies() : array();
	if ( $attrs ) {
		echo '<table class="va-table"><thead><tr><th>' . esc_html( vawc_t( 'Скажіть', 'Say' ) ) . '</th><th>' . esc_html( vawc_t( 'Значення у вашому магазині', 'Values in your store' ) ) . '</th></tr></thead><tbody>';
		foreach ( $attrs as $a ) {
			$tax   = wc_attribute_taxonomy_name( $a->attribute_name );
			$terms = taxonomy_exists( $tax ) ? get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 30, 'fields' => 'names' ) ) : array();
			$terms = is_wp_error( $terms ) ? array() : $terms;
			echo '<tr><td><b>' . esc_html( vawc_t( 'Атрибут ', 'Attribute ' ) . $a->attribute_label ) . '</b><br><span class="va-muted">' . esc_html( vawc_t( 'значення ', 'value ' ) ) . '…</span></td><td>' . ( $terms ? esc_html( implode( ', ', $terms ) ) : '<span class="va-muted">' . esc_html( vawc_t( 'значень ще немає — нові будуть створені автоматично', 'no values yet — new ones are created automatically' ) ) . '</span>' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p>' . esc_html( vawc_t( 'У WooCommerce ще немає глобальних атрибутів (Товари → Атрибути).', 'There are no global WooCommerce attributes yet (Products → Attributes).' ) ) . '</p>';
	}
	echo '<p>' . esc_html( vawc_t( 'Як диктувати:', 'How to dictate:' ) ) . '</p><pre class="va-pre">' . esc_html( vawc_t( 'Атрибут колір значення червоний значення жовтий Атрибут стан значення новий', 'Attribute color value red value yellow Attribute condition value new' ) ) . '</pre>';
	echo '<p>' . esc_html( vawc_t( 'Назва атрибута магазину також працює як маяк: «Колір червоний» = «Атрибут колір значення червоний». Якщо атрибута або його значення ще немає — вони створюються автоматично (новий атрибут з’явиться в Товари → Атрибути). Те саме з категоріями, мітками та брендом.', 'A store attribute name also works as a beacon: “Color red” = “Attribute color value red”. If the attribute or its value does not exist yet, it is created automatically (a new attribute appears under Products → Attributes). The same applies to categories, tags and brand.' ) ) . '</p>';
	$blocks[] = array( 'id' => 'va_i_attrs', 'title' => vawc_t( 'Атрибути вашого магазину', 'Your store attributes' ), 'html' => ob_get_clean() );

	// Варіативні товари
	ob_start();
	echo '<p>' . esc_html( vawc_t( 'Варіативний товар — це товар з комбінаціями атрибутів (наприклад, Колір × Розмір).', 'A variable product has attribute combinations (e.g. Color × Size).' ) ) . '</p>';
	echo '<ol><li>' . esc_html( vawc_t( 'Надиктуйте атрибути: «Атрибут Колір» → «червоний, синій», «Атрибут Розмір» → «S, M».', 'Dictate attributes: “Attribute Color” → “red, blue”, “Attribute Size” → “S, M”.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Скажіть «Варіації» → «так» — будуть створені всі комбінації за ціною товару.', 'Say “Variations” → “yes” — all combinations are created with the product price.' ) ) . '</li>';
	echo '<li>' . esc_html( vawc_t( 'Для окремих комбінацій скажіть «Варіація» → «червоний M ціна 300 кількість 4». Маяк «Варіація» можна повторювати.', 'For single combinations say “Variation” → “red M price 300 quantity 4”. The “Variation” beacon can be repeated.' ) ) . '</li></ol>';
	echo '<pre class="va-pre">' . esc_html( vawc_t(
		"Назва: Футболка\nЦіна: 400\nАтрибут Колір: червоний, синій\nАтрибут Розмір: S, M\nВаріації: так\nВаріація: червоний M ціна 450 кількість 3",
		"Name: T-shirt\nPrice: 400\nAttribute Color: red, blue\nAttribute Size: S, M\nVariations: yes\nVariation: red M price 450 quantity 3"
	) ) . '</pre>';
	echo '<p>' . esc_html( vawc_t( 'Спочатку продиктуйте основні поля товару (ціна, кількість), а вже потім «Варіація…». Усередині рядка «Варіація» слова «ціна», «кількість», «артикул» вважаються текстом варіації.', 'Dictate the main product fields (price, stock) first, then “Variation…”. Inside a “Variation” line the words “price”, “quantity”, “SKU” are treated as part of that variation.' ) ) . '</p>';
	echo '<p>' . esc_html( vawc_t( 'Атрибути надиктовуються так: «Атрибут колір значення червоний значення синій Атрибут розмір значення S значення M».', 'Dictate attributes like: “Attribute color value red value blue Attribute size value S value M”.' ) ) . '</p>';
	$blocks[] = array( 'id' => 'va_i_vars', 'title' => vawc_t( 'Варіативні товари', 'Variable products' ), 'html' => ob_get_clean() );

	// Категорії
	ob_start();
	$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 60, 'fields' => 'names' ) );
	if ( ! is_wp_error( $cats ) && $cats ) {
		echo '<p>' . esc_html( implode( ' · ', $cats ) ) . '</p>';
	} else {
		echo '<p>' . esc_html( vawc_t( 'Категорій ще немає — нові створюються автоматично.', 'No categories yet — new ones are created automatically.' ) ) . '</p>';
	}
	$blocks[] = array( 'id' => 'va_i_cats', 'title' => vawc_t( 'Ваші категорії', 'Your categories' ), 'html' => ob_get_clean() );

	return $blocks;
}

/* ---------------------------- КОРИСТУВАЧ, SKU & CSV ---------------------------- */

/** Пошук товару WooCommerce за артикулом (SKU). */
function vawc_find_product_by_sku( $sku ) {
	$sku = trim( (string) $sku );
	if ( '' === $sku ) {
		return 0;
	}
	if ( function_exists( 'wc_get_product_id_by_sku' ) ) {
		$id = (int) wc_get_product_id_by_sku( $sku );
		if ( $id > 0 ) {
			return $id;
		}
	}
	return 0;
}

/**
 * Знаходить існуючого користувача WordPress за ID, email, user_login, user_nicename або display_name.
 * Колонка «Користувач» (__author) — НЕ перетинається з атрибутом «Автор книги».
 */
function vawc_resolve_user_id( $value ) {
	static $cache = array();
	$raw          = trim( (string) $value );
	if ( '' === $raw ) {
		return 0;
	}
	$ck = strtolower( $raw );
	if ( isset( $cache[ $ck ] ) ) {
		return $cache[ $ck ];
	}
	$uid = 0;
	if ( ctype_digit( $raw ) ) {
		$u = get_user_by( 'id', absint( $raw ) );
		if ( $u ) {
			$uid = (int) $u->ID;
		}
	}
	if ( ! $uid && is_email( $raw ) ) {
		$u = get_user_by( 'email', $raw );
		if ( $u ) {
			$uid = (int) $u->ID;
		}
	}
	if ( ! $uid ) {
		$u = get_user_by( 'login', $raw );
		if ( $u ) {
			$uid = (int) $u->ID;
		}
	}
	if ( ! $uid ) {
		$slug = sanitize_title( $raw );
		if ( '' !== $slug ) {
			$u = get_user_by( 'slug', $slug );
			if ( $u ) {
				$uid = (int) $u->ID;
			}
		}
	}
	if ( ! $uid ) {
		global $wpdb;
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $raw, 'UTF-8' ) : strtolower( $raw );
		$found = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->users} WHERE LOWER(display_name) = %s LIMIT 1",
				$lower
			)
		);
		if ( $found > 0 ) {
			$uid = $found;
		}
	}
	$cache[ $ck ] = $uid;
	return $uid;
}

function vawc_format_product_author( $author_id ) {
	static $acache = array();
	$author_id     = absint( $author_id );
	if ( ! $author_id ) {
		return '';
	}
	if ( isset( $acache[ $author_id ] ) ) {
		return $acache[ $author_id ];
	}
	$u                    = get_userdata( $author_id );
	$acache[ $author_id ] = $u ? (string) $u->user_login : '';
	return $acache[ $author_id ];
}

function vawc_csv_columns() {
	$cols   = array();
	$cols[] = array( 'ID', '__id' );
	$cols[] = array( vawc_t( 'Користувач', 'User' ), '__author' );
	foreach ( array( 'name', 'sku', 'price', 'sale', 'stock', 'weight', 'brand', 'category', 'tags', 'description' ) as $k ) {
		$d      = vawc_field_def( $k );
		$cols[] = array( vawc_label( $d ), $k );
	}
	$cols[] = array( 'Images', '__images' );
	foreach ( vawc_attr_defs() as $a ) {
		$cols[] = array( vawc_t( 'Атрибут ', 'Attribute ' ) . $a['label'], $a['key'] );
	}
	return $cols;
}

/** Опис усіх цільових полів для інтерактивного аналізу та підстановки колонок CSV. */
function vawc_csv_target_defs() {
	$out   = array();
	$out[] = array(
		'key'     => '__id',
		'label'   => vawc_t( 'ID товару (для оновлення за ID)', 'Product ID (for ID update)' ),
		'aliases' => array( 'id', 'product id', 'post id', 'айді', 'ід' ),
	);
	foreach ( array(
		'seo_title' => vawc_t( 'SEO Title', 'SEO Title' ),
		'seo_description' => vawc_t( 'SEO Description', 'SEO Description' ),
		'focus_keyword' => vawc_t( 'Focus Keyword', 'Focus Keyword' ),
		'image_alt' => vawc_t( 'ALT зображення', 'Image ALT' ),
		'image_title' => vawc_t( 'Назва зображення', 'Image title' ),
		'image_caption' => vawc_t( 'Підпис зображення', 'Image caption' ),
		'image_description' => vawc_t( 'Опис зображення', 'Image description' ),
	) as $meta_key => $meta_label ) {
		$out[] = array( 'key' => $meta_key, 'label' => $meta_label, 'aliases' => array( strtolower( $meta_key ), strtolower( str_replace( '_', ' ', $meta_key ) ) ) );
	}
	$out[] = array( 'key' => 'meta:custom_key', 'label' => vawc_t( 'Довільне meta-поле (заголовок CSV: meta:meta_key)', 'Custom meta (CSV header: meta:meta_key)' ), 'aliases' => array( 'custom meta', 'custom meta field' ) );
	$out[] = array(
		'key'     => '__author',
		'label'   => vawc_t( 'Користувач (прив’язка до WP-користувача)', 'User (bind to WP user)' ),
		'aliases' => array(
			'користувач', 'ористувач', 'пользователь', 'user', 'wp user', 'wp_user',
			'post_author', 'author_id', 'user_id', 'user_login', 'user_email',
			'власник', 'owner', 'автор товару', 'автор запису',
		),
	);
	foreach ( array( 'name', 'sku', 'price', 'sale', 'stock', 'weight', 'brand', 'category', 'tags', 'description' ) as $k ) {
		$d = vawc_field_def( $k );
		if ( ! $d ) {
			continue;
		}
		$al = array( $d['ua'], $d['en'] );
		if ( ! empty( $d['aliases'] ) ) {
			$al = array_merge( $al, $d['aliases'] );
		}
		$out[] = array(
			'key'     => $k,
			'label'   => vawc_label( $d ),
			'aliases' => array_values( array_unique( array_filter( array_map( 'vawc_norm', $al ) ) ) ),
		);
	}
	$out[] = array(
		'key'     => '__images',
		'label'   => vawc_t( 'Зображення / Фото (URL або назва файлу)', 'Images (URL or filename)' ),
		'aliases' => array( 'images', 'image', 'фото', 'зображення', 'картинки', 'pictures', 'img', 'фотографії', 'фотографія', 'картинка', 'gallery', 'галерея', 'photo', 'photos', 'изображения', 'обкладинка', 'thumbnail', 'image url', 'image urls' ),
	);
	foreach ( vawc_attr_defs() as $a ) {
		$out[] = array(
			'key'     => $a['key'],
			'label'   => vawc_t( 'Атрибут ', 'Attribute ' ) . $a['label'],
			'aliases' => array_values( array_unique( array_filter( array(
				vawc_norm( 'Атрибут ' . $a['label'] ),
				vawc_norm( 'Attribute ' . $a['label'] ),
				vawc_norm( $a['label'] ),
				vawc_norm( $a['slug'] ),
			) ) ) ),
		);
	}
	return $out;
}

function vawc_csv_extra_aliases() {
	$m = array(
		'id'               => '__id',
		'product id'       => '__id',
		'post id'          => '__id',
		'images'           => '__images',
		'image'            => '__images',
		'фото'             => '__images',
		'зображення'       => '__images',
		'картинки'         => '__images',
		'pictures'         => '__images',
		'img'              => '__images',
		'фотографії'       => '__images',
		'фотографія'       => '__images',
		'картинка'         => '__images',
		'gallery'          => '__images',
		'галерея'          => '__images',
		'photo'            => '__images',
		'photos'           => '__images',
		'изображения'      => '__images',
		'обкладинка'       => '__images',
		'thumbnail'        => '__images',
		'image url'        => '__images',
		'image urls'       => '__images',
		'користувач'       => '__author',
		'ористувач'        => '__author',
		'пользователь'     => '__author',
		'user'             => '__author',
		'wp user'          => '__author',
		'post author'      => '__author',
		'user login'       => '__author',
		'user email'       => '__author',
		'user id'          => '__author',
		'author id'        => '__author',
		'власник'          => '__author',
		'owner'            => '__author',
		'автор товару'     => '__author',
		'автор запису'     => '__author',
	);
	foreach ( vawc_attr_defs() as $a ) {
		$m[ vawc_norm( 'Атрибут ' . $a['label'] ) ]   = $a['key'];
		$m[ vawc_norm( 'Attribute ' . $a['label'] ) ] = $a['key'];
		$lbl_norm = vawc_norm( $a['label'] );
		if ( $lbl_norm && ! isset( $m[ $lbl_norm ] ) ) {
			$m[ $lbl_norm ] = $a['key'];
		}
	}
	return $m;
}

function vawc_csv_example_rows( $cols ) {
	$cu  = wp_get_current_user();
	$ex  = array(
		'__id'        => '',
		'__author'    => ( $cu && $cu->exists() ) ? $cu->user_login : 'admin',
		'name'        => 'Футболка',
		'sku'         => 'TS-001',
		'price'       => '400',
		'sale'        => '',
		'stock'       => '10',
		'weight'      => '0.2',
		'brand'       => 'Nike',
		'category'    => 'Одяг > Футболки',
		'tags'        => 'новинка, хіт',
		'description' => 'Бавовняна футболка',
		'__images'    => 'https://example.com/photo1.jpg',
	);
	$row = array();
	foreach ( $cols as $c ) {
		$row[] = isset( $ex[ $c[1] ] ) ? $ex[ $c[1] ] : '';
	}
	return array( $row );
}

function vawc_term_names_csv( $pid, $tax ) {
	if ( ! taxonomy_exists( $tax ) ) {
		return '';
	}
	$terms = wp_get_object_terms( $pid, $tax, array( 'fields' => 'names' ) );
	if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
		return '';
	}
	return implode( ', ', $terms );
}

/** Точна кількість товарів для експорту (без обмежень). */
function vawc_count_export_products() {
	global $wpdb;
	return (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ('publish','draft','private','pending')"
	);
}

function vawc_product_image_urls( $p ) {
	$imgs = array();
	if ( $p->get_image_id() ) {
		$u = wp_get_attachment_url( $p->get_image_id() );
		if ( $u ) {
			$imgs[] = $u;
		}
	}
	foreach ( $p->get_gallery_image_ids() as $gid ) {
		$u = wp_get_attachment_url( $gid );
		if ( $u ) {
			$imgs[] = $u;
		}
	}
	return array_values( array_unique( array_filter( $imgs ) ) );
}

function vawc_export_row_for_product( $p, $cols, $attrs = null ) {
	if ( null === $attrs ) {
		$attrs = vawc_attr_defs();
	}
	$pid  = $p->get_id();
	$post = get_post( $pid );
	$vals = array(
		'__id'        => (string) $pid,
		'__author'    => $post ? vawc_format_product_author( $post->post_author ) : '',
		'name'        => $p->get_name(),
		'sku'         => $p->get_sku(),
		'price'       => $p->get_regular_price(),
		'sale'        => $p->get_sale_price(),
		'stock'       => $p->get_stock_quantity(),
		'weight'      => $p->get_weight(),
		'brand'       => vawc_term_names_csv( $pid, 'product_brand' ),
		'category'    => vawc_term_names_csv( $pid, 'product_cat' ),
		'tags'        => vawc_term_names_csv( $pid, 'product_tag' ),
		'description' => $p->get_description(),
		'__images'    => implode( ', ', vawc_product_image_urls( $p ) ),
	);
	foreach ( $attrs as $a ) {
		$tax = wc_attribute_taxonomy_name( $a['slug'] );
		$vals[ $a['key'] ] = vawc_term_names_csv( $pid, $tax );
	}
	$row = array();
	foreach ( $cols as $c ) {
		$v     = isset( $vals[ $c[1] ] ) ? $vals[ $c[1] ] : '';
		$row[] = is_string( $v ) && preg_match( '/^[=+\-@]/', $v ) ? "'" . $v : $v; // захист від CSV-ін'єкцій
	}
	return $row;
}

function vawc_csv_export_rows( $cols, $limit = -1, $offset = 0 ) {
	$rows  = array();
	$attrs = vawc_attr_defs();
	$args  = array(
		'limit'   => (int) $limit,
		'offset'  => max( 0, (int) $offset ),
		'status'  => array( 'publish', 'draft', 'private', 'pending' ),
		'return'  => 'objects',
		'orderby' => 'ID',
		'order'   => 'DESC',
	);
	$items = wc_get_products( $args );
	foreach ( $items as $p ) {
		$rows[] = vawc_export_row_for_product( $p, $cols, $attrs );
	}
	return $rows;
}

function vawc_sanitize_upload_folder( $folder ) {
	$folder = str_replace( '\\', '/', trim( (string) $folder ) );
	$folder = preg_replace( '#^/?(?:wp-content/)?uploads/#i', '', $folder );
	$parts  = array();
	foreach ( explode( '/', $folder ) as $seg ) {
		$seg = trim( (string) $seg );
		if ( '' === $seg || '.' === $seg || '..' === $seg ) {
			continue;
		}
		$seg = preg_replace( '/[\x00-\x1f<>:"|?*]/', '', $seg );
		if ( '' !== $seg ) {
			$parts[] = $seg;
		}
	}
	return implode( '/', $parts );
}

function vawc_upload_folders() {
	$up = wp_upload_dir();
	if ( empty( $up['basedir'] ) || ! is_dir( $up['basedir'] ) ) {
		return array();
	}
	$basedir = rtrim( str_replace( '\\', '/', $up['basedir'] ), '/' );
	$skip    = array( 'wc-logs', 'woocommerce_uploads', 'hivepress', 'cache', 'tmp', 'backup', 'backups', 'et_temp' );
	$found   = array();
	$lv1     = @scandir( $basedir );
	if ( is_array( $lv1 ) ) {
		foreach ( $lv1 as $d1 ) {
			if ( '.' === $d1 || '..' === $d1 || '.' === $d1[0] ) {
				continue;
			}
			if ( preg_match( '/^\d{4}$/', $d1 ) || in_array( strtolower( $d1 ), $skip, true ) ) {
				continue;
			}
			$p1 = $basedir . '/' . $d1;
			if ( ! is_dir( $p1 ) ) {
				continue;
			}
			$found[] = $d1;
			$lv2     = @scandir( $p1 );
			if ( is_array( $lv2 ) ) {
				foreach ( $lv2 as $d2 ) {
					if ( '.' === $d2 || '..' === $d2 || '.' === $d2[0] || in_array( strtolower( $d2 ), $skip, true ) ) {
						continue;
					}
					if ( is_dir( $p1 . '/' . $d2 ) ) {
						$found[] = $d1 . '/' . $d2;
						if ( count( $found ) >= 80 ) {
							break 2;
						}
					}
				}
			}
			if ( count( $found ) >= 80 ) {
				break;
			}
		}
	}
	natcasesort( $found );
	return array_values( array_unique( $found ) );
}

function vawc_minimal_image_metadata( $file, $basedir = '' ) {
	$rel = function_exists( '_wp_relative_upload_path' ) ? _wp_relative_upload_path( $file ) : '';
	if ( '' === $rel && '' !== $basedir ) {
		$nf = str_replace( '\\', '/', $file );
		$nb = rtrim( str_replace( '\\', '/', $basedir ), '/' ) . '/';
		if ( 0 === strpos( $nf, $nb ) ) {
			$rel = substr( $nf, strlen( $nb ) );
		}
	}
	if ( '' === $rel ) {
		$rel = wp_basename( $file );
	}
	$size = @getimagesize( $file );
	return array(
		'width'    => ( is_array( $size ) && ! empty( $size[0] ) ) ? (int) $size[0] : 0,
		'height'   => ( is_array( $size ) && ! empty( $size[1] ) ) ? (int) $size[1] : 0,
		'file'     => $rel,
		'filesize' => @is_file( $file ) ? (int) @filesize( $file ) : 0,
		'sizes'    => array(),
	);
}

function vawc_folder_disk_index( $dir ) {
	static $idx = array();
	$dir = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
	if ( isset( $idx[ $dir ] ) ) {
		return $idx[ $dir ];
	}
	$exact = array();
	$stem  = array();
	if ( is_dir( $dir ) ) {
		$entries = @scandir( $dir );
		if ( is_array( $entries ) ) {
			foreach ( $entries as $fn ) {
				if ( '.' === $fn || '..' === $fn || '.' === $fn[0] ) {
					continue;
				}
				if ( ! preg_match( '/\.(?:jpe?g|png|gif|webp|avif|bmp)$/i', $fn ) ) {
					continue;
				}
				$full = $dir . '/' . $fn;
				if ( ! is_file( $full ) ) {
					continue;
				}
				$low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $fn, 'UTF-8' ) : strtolower( $fn );
				$exact[ $low ] = $full;
				$is_crop = (bool) preg_match( '/-(?:\d+x\d+|scaled|rotated)\.[a-z0-9]{2,5}$/i', $fn );
				$st = pathinfo( $fn, PATHINFO_FILENAME );
				$st_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $st, 'UTF-8' ) : strtolower( $st );
				if ( '' !== $st_low && ( ! $is_crop || ! isset( $stem[ $st_low ] ) ) ) {
					$stem[ $st_low ] = $full;
				}
			}
		}
	}
	$idx[ $dir ] = array( 'exact' => $exact, 'stem' => $stem );
	return $idx[ $dir ];
}

function vawc_register_disk_attachment( $disk_cand, $pid, $basedir, $no_thumbs ) {
	global $wpdb;
	$disk_cand = str_replace( '\\', '/', (string) $disk_cand );
	$basedir   = rtrim( str_replace( '\\', '/', (string) $basedir ), '/' );
	$rel_disk  = function_exists( '_wp_relative_upload_path' ) ? _wp_relative_upload_path( $disk_cand ) : '';
	if ( '' === $rel_disk && 0 === strpos( $disk_cand, $basedir . '/' ) ) {
		$rel_disk = substr( $disk_cand, strlen( $basedir ) + 1 );
	}
	if ( '' !== $rel_disk ) {
		$eid = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'attachment' AND p.post_status != 'trash' AND pm.meta_key = '_wp_attached_file' AND pm.meta_value = %s ORDER BY p.ID DESC LIMIT 1",
				$rel_disk
			)
		);
		if ( $eid > 0 ) {
			return $eid;
		}
	}
	$ft  = wp_check_filetype( $disk_cand, null );
	$aid = wp_insert_attachment(
		array(
			'post_mime_type' => ! empty( $ft['type'] ) ? $ft['type'] : 'image/jpeg',
			'post_title'     => sanitize_text_field( pathinfo( $disk_cand, PATHINFO_FILENAME ) ),
			'post_status'    => 'inherit',
		),
		$disk_cand,
		absint( $pid )
	);
	if ( $aid && ! is_wp_error( $aid ) ) {
		if ( $no_thumbs ) {
			wp_update_attachment_metadata( $aid, vawc_minimal_image_metadata( $disk_cand, $basedir ) );
		} else {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			wp_update_attachment_metadata( $aid, wp_generate_attachment_metadata( $aid, $disk_cand ) );
		}
		return (int) $aid;
	}
	return 0;
}

function vawc_find_existing_attachment( $ref, $pid = 0, $img_opts = array() ) {
	static $cache = array();
	$raw = trim( (string) $ref, " \t\n\r\0\x0B\"'" );
	if ( '' === $raw ) {
		return 0;
	}
	$img_folder = ! empty( $img_opts['folder'] ) ? vawc_sanitize_upload_folder( $img_opts['folder'] ) : '';
	$no_thumbs  = ! empty( $img_opts['no_thumbs'] );
	$ckey       = $img_folder . '|' . ( $no_thumbs ? '1' : '0' ) . '|' . $raw;
	if ( isset( $cache[ $ckey ] ) ) {
		return $cache[ $ckey ];
	}
	global $wpdb;

	// 1. Числовий ID вкладення
	if ( ctype_digit( $raw ) ) {
		$cand_id = absint( $raw );
		$att     = $cand_id ? get_post( $cand_id ) : null;
		if ( $att && 'attachment' === $att->post_type && 'trash' !== $att->post_status ) {
			$cache[ $ckey ] = $cand_id;
			return $cand_id;
		}
	}

	$no_q = preg_replace( '/[?#].*$/', '', $raw );
	$dec  = rawurldecode( $no_q );

	// 2. Пошук через attachment_url_to_postid (разом з варіантами http/https)
	if ( preg_match( '#^https?://#i', $no_q ) ) {
		$url_cands = array( $no_q );
		if ( $dec !== $no_q ) {
			$url_cands[] = $dec;
		}
		$flipped = ( 0 === stripos( $no_q, 'https://' ) )
			? preg_replace( '#^https://#i', 'http://', $no_q )
			: preg_replace( '#^http://#i', 'https://', $no_q );
		$url_cands[] = $flipped;
		foreach ( $url_cands as $uc ) {
			$eid = (int) attachment_url_to_postid( $uc );
			if ( $eid > 0 ) {
				$cache[ $ckey ] = $eid;
				return $eid;
			}
		}
	}

	// 3. Відносний шлях в uploads, вибрана папка фото або витяг після /uploads/
	$base      = wp_basename( $no_q );
	$base_dec  = wp_basename( $dec );
	$lower_dec = function_exists( 'mb_strtolower' ) ? mb_strtolower( $base_dec, 'UTF-8' ) : strtolower( $base_dec );
	$rel_cands = array();
	if ( preg_match( '#/wp-content/uploads/(.+)$#i', $no_q, $um ) || preg_match( '#/uploads/(.+)$#i', $no_q, $um ) ) {
		$rel_cands[] = ltrim( $um[1], '/' );
		$rel_cands[] = ltrim( rawurldecode( $um[1] ), '/' );
	} elseif ( ! preg_match( '#^https?://#i', $no_q ) && false !== strpos( $no_q, '/' ) ) {
		$trimmed_rel = ltrim( preg_replace( '#^/?wp-content/uploads/#i', '', $no_q ), '/' );
		if ( '' !== $trimmed_rel ) {
			$rel_cands[] = $trimmed_rel;
			$rel_cands[] = rawurldecode( $trimmed_rel );
		}
	}
	if ( '' !== $img_folder ) {
		foreach ( array( $base_dec, $base, sanitize_file_name( $base_dec ), $lower_dec ) as $fb ) {
			if ( '' !== $fb ) {
				$rel_cands[] = $img_folder . '/' . ltrim( $fb, '/' );
			}
		}
	}
	$rel_cands = array_values( array_unique( array_filter( $rel_cands ) ) );
	foreach ( $rel_cands as $rel ) {
		$eid = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'attachment' AND p.post_status != 'trash' AND pm.meta_key = '_wp_attached_file' AND pm.meta_value = %s ORDER BY p.ID DESC LIMIT 1",
				$rel
			)
		);
		if ( $eid > 0 ) {
			$cache[ $ckey ] = $eid;
			return $eid;
		}
	}

	$fn_cands = array();
	foreach ( array( $base, $base_dec, sanitize_file_name( $base_dec ), $lower_dec ) as $bc ) {
		if ( '' !== $bc && ! in_array( $bc, $fn_cands, true ) ) {
			$fn_cands[] = $bc;
		}
		$unscaled = preg_replace( '/-(?:scaled|rotated|e\d+|\d+x\d+)(\.[a-z0-9]{2,5})$/i', '$1', $bc );
		if ( $unscaled && $unscaled !== $bc && ! in_array( $unscaled, $fn_cands, true ) ) {
			$fn_cands[] = $unscaled;
		}
	}
	$stem    = pathinfo( $base_dec, PATHINFO_FILENAME );
	$up      = wp_upload_dir();
	$basedir = ! empty( $up['basedir'] ) ? rtrim( str_replace( '\\', '/', $up['basedir'] ), '/' ) : '';

	// 3b. Пріоритет вибраної папки фото на диску (наприклад uploads/books/), щоб уникнути старих дублів у Медіатеці
	if ( '' !== $basedir && '' !== $img_folder ) {
		$disk_cand = '';
		foreach ( $rel_cands as $rel ) {
			if ( 0 === strpos( $rel, $img_folder . '/' ) ) {
				$try = $basedir . '/' . ltrim( $rel, '/' );
				if ( file_exists( $try ) && is_file( $try ) ) {
					$disk_cand = $try;
					break;
				}
			}
		}
		if ( '' === $disk_cand ) {
			$fidx = vawc_folder_disk_index( $basedir . '/' . $img_folder );
			foreach ( $fn_cands as $fn ) {
				$fn_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $fn, 'UTF-8' ) : strtolower( $fn );
				if ( isset( $fidx['exact'][ $fn_low ] ) ) {
					$disk_cand = $fidx['exact'][ $fn_low ];
					break;
				}
			}
			if ( '' === $disk_cand && '' !== $stem ) {
				$stem_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $stem, 'UTF-8' ) : strtolower( $stem );
				$slug_low = strtolower( sanitize_title( $stem ) );
				if ( isset( $fidx['stem'][ $stem_low ] ) ) {
					$disk_cand = $fidx['stem'][ $stem_low ];
				} elseif ( isset( $fidx['stem'][ $slug_low ] ) ) {
					$disk_cand = $fidx['stem'][ $slug_low ];
				}
			}
		}
		if ( '' !== $disk_cand ) {
			$reg_id = vawc_register_disk_attachment( $disk_cand, $pid, $basedir, $no_thumbs );
			if ( $reg_id > 0 ) {
				$cache[ $ckey ] = $reg_id;
				return $reg_id;
			}
		}
	}

	// 4. Пошук у Медіатеці за назвою файлу (_wp_attached_file / guid / -scaled / slug / post_title)
	foreach ( $fn_cands as $fn ) {
		$like_tail = '%/' . $wpdb->esc_like( $fn );
		$eid       = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'attachment' AND p.post_status != 'trash' AND pm.meta_key = '_wp_attached_file' AND (pm.meta_value = %s OR pm.meta_value LIKE %s) ORDER BY p.ID DESC LIMIT 1",
				$fn,
				$like_tail
			)
		);
		if ( $eid > 0 ) {
			$cache[ $ckey ] = $eid;
			return $eid;
		}
		if ( preg_match( '/^(.+)(\.[a-z0-9]{2,5})$/i', $fn, $em ) ) {
			$scaled_fn   = $em[1] . '-scaled' . $em[2];
			$scaled_tail = '%/' . $wpdb->esc_like( $scaled_fn );
			$eid         = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'attachment' AND p.post_status != 'trash' AND pm.meta_key = '_wp_attached_file' AND (pm.meta_value = %s OR pm.meta_value LIKE %s) ORDER BY p.ID DESC LIMIT 1",
					$scaled_fn,
					$scaled_tail
				)
			);
			if ( $eid > 0 ) {
				$cache[ $ckey ] = $eid;
				return $eid;
			}
		}
		$eid = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status != 'trash' AND guid LIKE %s ORDER BY ID DESC LIMIT 1",
				$like_tail
			)
		);
		if ( $eid > 0 ) {
			$cache[ $ckey ] = $eid;
			return $eid;
		}
	}

	// 5. Пошук за назвою без розширення (post_name / post_title або файл з будь-яким розширенням)
	if ( '' !== $stem && strlen( $stem ) >= 2 ) {
		$slug_stem = sanitize_title( $stem );
		$eid       = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status != 'trash' AND post_mime_type LIKE 'image/%%' AND (post_name = %s OR post_title = %s OR post_title = %s) ORDER BY ID DESC LIMIT 1",
				$slug_stem,
				$stem,
				$base_dec
			)
		);
		if ( $eid > 0 ) {
			$cache[ $ckey ] = $eid;
			return $eid;
		}
		if ( false === strpos( $base_dec, '.' ) ) {
			$eid = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'attachment' AND p.post_status != 'trash' AND p.post_mime_type LIKE 'image/%%' AND pm.meta_key = '_wp_attached_file' AND (pm.meta_value LIKE %s OR pm.meta_value LIKE %s) ORDER BY p.ID DESC LIMIT 1",
					$wpdb->esc_like( $stem ) . '.%',
					'%/' . $wpdb->esc_like( $stem ) . '.%'
				)
			);
			if ( $eid > 0 ) {
				$cache[ $ckey ] = $eid;
				return $eid;
			}
		}
	}

	// 6. Якщо файл фізично лежить у wp-content/uploads/ (за відносним шляхом або в корені uploads), але ще не зареєстрований — реєструємо без дублів
	if ( '' !== $basedir ) {
		$disk_cand = '';
		foreach ( $rel_cands as $rel ) {
			$try = $basedir . '/' . ltrim( $rel, '/' );
			if ( file_exists( $try ) && is_file( $try ) ) {
				$disk_cand = $try;
				break;
			}
		}
		if ( '' === $disk_cand && ! preg_match( '#^https?://#i', $no_q ) ) {
			foreach ( $fn_cands as $fn ) {
				$try = $basedir . '/' . ltrim( $fn, '/' );
				if ( file_exists( $try ) && is_file( $try ) ) {
					$disk_cand = $try;
					break;
				}
			}
		}
		if ( '' !== $disk_cand ) {
			$reg_id = vawc_register_disk_attachment( $disk_cand, $pid, $basedir, $no_thumbs );
			if ( $reg_id > 0 ) {
				$cache[ $ckey ] = $reg_id;
				return $reg_id;
			}
		}
	}

	$cache[ $ckey ] = 0;
	return 0;
}

function vawc_resolve_or_sideload_images( $pid, $urls, &$warnings = null, $img_opts = array() ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$img_folder = ! empty( $img_opts['folder'] ) ? vawc_sanitize_upload_folder( $img_opts['folder'] ) : '';
	$no_thumbs  = ! empty( $img_opts['no_thumbs'] );
	$ids        = array();
	$pending_dl = array();

	foreach ( array_slice( (array) $urls, 0, 10 ) as $ref ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref ) {
			continue;
		}
		$existing = vawc_find_existing_attachment( $ref, $pid, $img_opts );
		if ( $existing > 0 ) {
			$ids[] = (int) $existing;
			continue;
		}
		if ( preg_match( '#^https?://#i', $ref ) ) {
			$pending_dl[] = $ref;
		} elseif ( is_array( $warnings ) ) {
			$warnings[] = vawc_t( 'Фото не знайдено на сайті: ', 'Image not found on site: ' ) . $ref;
		}
	}

	if ( $pending_dl ) {
		$dir_cb = null;
		if ( '' !== $img_folder ) {
			$dir_cb = function ( $dirs ) use ( $img_folder ) {
				$sub = '/' . $img_folder;
				$dirs['subdir'] = $sub;
				$dirs['path']   = rtrim( $dirs['basedir'], '/\\' ) . $sub;
				$dirs['url']    = rtrim( $dirs['baseurl'], '/' ) . $sub;
				wp_mkdir_p( $dirs['path'] );
				return $dirs;
			};
			add_filter( 'upload_dir', $dir_cb );
		}
		if ( $no_thumbs ) {
			add_filter( 'intermediate_image_sizes_advanced', '__return_empty_array', 999 );
			add_filter( 'fallback_intermediate_image_sizes', '__return_empty_array', 999 );
			add_filter( 'big_image_size_threshold', '__return_false', 999 );
		}
		try {
			foreach ( $pending_dl as $ref ) {
				$url = esc_url_raw( $ref );
				$id  = $url ? media_sideload_image( $url, $pid, null, 'id' ) : new WP_Error( 'bad_url', 'Invalid URL' );
				if ( ! is_wp_error( $id ) && $id ) {
					$ids[] = (int) $id;
				} elseif ( is_array( $warnings ) ) {
					$warnings[] = vawc_t( 'Не вдалося завантажити фото: ', 'Could not load image: ' ) . $ref . ( is_wp_error( $id ) ? ' (' . $id->get_error_message() . ')' : '' );
				}
			}
		} finally {
			if ( $dir_cb ) {
				remove_filter( 'upload_dir', $dir_cb );
			}
			if ( $no_thumbs ) {
				remove_filter( 'intermediate_image_sizes_advanced', '__return_empty_array', 999 );
				remove_filter( 'fallback_intermediate_image_sizes', '__return_empty_array', 999 );
				remove_filter( 'big_image_size_threshold', '__return_false', 999 );
			}
		}
	}
	return $ids;
}

/* ---------------------------- СТВОРЕННЯ ТОВАРУ ---------------------------- */
/** Транслітерація назви в латинський slug (для slug атрибута WooCommerce). */
function vawc_slug( $s ) {
	$map = array( 'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'h', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ye', 'ж' => 'zh', 'з' => 'z', 'и' => 'y', 'і' => 'i', 'ї' => 'yi', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ь' => '', 'ю' => 'yu', 'я' => 'ya', 'ы' => 'y', 'э' => 'e', 'ё' => 'yo', 'ъ' => '' );
	$s   = strtr( mb_strtolower( (string) $s, 'UTF-8' ), $map );
	$s   = sanitize_title( $s );
	return substr( $s, 0, 20 );
}

/**
 * Глобальний атрибут за назвою: існуючий або НОВИЙ (створюється автоматично).
 * Повертає назву таксономії (pa_xxx) або '' якщо не вдалося.
 */
function vawc_ensure_global_attr( $label ) {
	$label = trim( $label );
	$key   = vawc_resolve_attr( $label );
	if ( $key ) {
		return wc_attribute_taxonomy_name( substr( $key, 5 ) );
	}
	$slug = vawc_slug( $label );
	if ( '' === $slug || ! function_exists( 'wc_create_attribute' ) ) {
		return '';
	}
	$id = wc_create_attribute( array( 'name' => $label, 'slug' => $slug, 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false ) );
	if ( is_wp_error( $id ) ) {
		return taxonomy_exists( wc_attribute_taxonomy_name( $slug ) ) ? wc_attribute_taxonomy_name( $slug ) : '';
	}
	delete_transient( 'wc_attribute_taxonomies' );
	$tax = wc_attribute_taxonomy_name( $slug );
	if ( ! taxonomy_exists( $tax ) ) {
		register_taxonomy( $tax, array( 'product' ), array( 'labels' => array( 'name' => $label ), 'hierarchical' => false, 'show_ui' => false, 'query_var' => true, 'rewrite' => false, 'public' => false ) );
	}
	return $tax;
}

function vawc_split_values( $s ) {
	return array_values( array_unique( array_filter( array_map( 'trim', preg_split( '/[,;]+/u', (string) $s ) ) ) ) );
}

function vawc_parse_variation_line( $line, $axes ) {
	$price = $stock = $sku = '';
	if ( preg_match( '/(?:ціна|ціну|цена|price)\s*[:=]?\s*(-?\d+(?:[.,]\d+)?)/iu', $line, $m ) ) {
		$price = vawc_num( $m[1] );
		$line  = str_replace( $m[0], ' ', $line );
	}
	if ( preg_match( '/(?:кількість|кількості|запас|залишок|stock|qty|quantity)\s*[:=]?\s*(\d+)/iu', $line, $m ) ) {
		$stock = $m[1];
		$line  = str_replace( $m[0], ' ', $line );
	}
	if ( preg_match( '/(?:артикул|sku)\s*[:=]?\s*([\w\-\.]+)/iu', $line, $m ) ) {
		$sku  = $m[1];
		$line = str_replace( $m[0], ' ', $line );
	}
	$n   = ' ' . vawc_norm( $line ) . ' ';
	$sel = array();
	foreach ( $axes as $ai => $ax ) {
		$best = -1;
		$bl   = 0;
		foreach ( $ax['opts'] as $oi => $o ) {
			$t = vawc_norm( $o['text'] );
			if ( '' === $t ) {
				continue;
			}
			$t = ' ' . $t . ' ';
			if ( false !== strpos( $n, $t ) && strlen( $t ) > $bl ) {
				$best = $oi;
				$bl   = strlen( $t );
			}
		}
		if ( $best >= 0 ) {
			$sel[ $ai ] = $best;
		}
	}
	return array( $sel, $price, $stock, $sku );
}

function vawc_combos( $axes, $cap = 100 ) {
	$combos = array( array() );
	foreach ( $axes as $ai => $ax ) {
		$next = array();
		foreach ( $combos as $c ) {
			foreach ( array_keys( $ax['opts'] ) as $oi ) {
				$cc        = $c;
				$cc[ $ai ] = $oi;
				$next[]    = $cc;
				if ( count( $next ) >= $cap ) {
					break 2;
				}
			}
		}
		$combos = $next;
	}
	return $combos;
}

/**
 * Apply SEO metadata and safe custom CSV meta mappings to a WooCommerce product.
 * CSV headers may use "meta:your_meta_key" for any non-reserved custom field.
 */
function vawc_apply_seo_and_custom_meta( $post_id, $data ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! is_array( $data ) ) return;
	$seo = array(
		'seo_title'       => array( 'rank_math_title', '_yoast_wpseo_title' ),
		'seo_description' => array( 'rank_math_description', '_yoast_wpseo_metadesc' ),
		'focus_keyword'   => array( 'rank_math_focus_keyword', '_yoast_wpseo_focuskw' ),
	);
	foreach ( $seo as $field => $keys ) {
		if ( ! isset( $data[ $field ] ) || '' === trim( (string) $data[ $field ] ) ) continue;
		foreach ( $keys as $key ) update_post_meta( $post_id, $key, sanitize_text_field( $data[ $field ] ) );
	}
	foreach ( $data as $field => $value ) {
		if ( 0 !== strpos( (string) $field, 'meta:' ) || '' === trim( (string) $value ) ) continue;
		$key = sanitize_key( substr( (string) $field, 5 ) );
		if ( '' === $key || preg_match( '/^(?:_wp_|_edit_|_thumbnail_id$|_product_|_regular_price$|_sale_price$|_stock$|_sku$|_price$|_manage_stock$)/', $key ) ) continue;
		update_post_meta( $post_id, $key, sanitize_textarea_field( (string) $value ) );
	}
	$product_obj = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;
	$image_id    = $product_obj ? (int) $product_obj->get_image_id() : 0;
	if ( $image_id ) {
		$attachment_update = array( 'ID' => $image_id );
		if ( ! empty( $data['image_title'] ) ) $attachment_update['post_title'] = sanitize_text_field( $data['image_title'] );
		if ( ! empty( $data['image_caption'] ) ) $attachment_update['post_excerpt'] = sanitize_text_field( $data['image_caption'] );
		if ( ! empty( $data['image_description'] ) ) $attachment_update['post_content'] = sanitize_textarea_field( $data['image_description'] );
		if ( count( $attachment_update ) > 1 ) wp_update_post( $attachment_update );
		if ( ! empty( $data['image_alt'] ) ) update_post_meta( $image_id, '_wp_attachment_image_alt', sanitize_text_field( $data['image_alt'] ) );
	}
}

function vawc_create_item( $p, $imgs = array(), $urls = array(), $img_opts = array() ) {
	if ( ! class_exists( 'WC_Product_Simple' ) ) {
		return new WP_Error( 'wc', vawc_t( 'WooCommerce не активний', 'WooCommerce is not active' ) );
	}
	$d    = $p['data'];
	$rep  = $p['rep'];
	$warn = array();
	if ( empty( $d['name'] ) ) {
		return new WP_Error( 'name', vawc_t( 'Вкажіть назву товару (маяк «Назва»)', 'Enter the product name (beacon “Name”)' ) );
	}

	// --- атрибути: назви зі слів диктовки зіставляються з атрибутами магазину ---
	$custom_left = array();
	foreach ( (array) $p['custom'] as $cname => $cval ) {
		$ck = vawc_resolve_attr( $cname );
		if ( $ck ) {
			$d[ $ck ] = isset( $d[ $ck ] ) ? $d[ $ck ] . ', ' . $cval : $cval;
		} else {
			$custom_left[ $cname ] = $cval;
		}
	}
	$attr_in = array();
	foreach ( $d as $k => $v ) {
		if ( 0 !== strpos( $k, 'attr:' ) ) {
			continue;
		}
		$slug = substr( $k, 5 );
		$tax  = wc_attribute_taxonomy_name( $slug );
		if ( ! taxonomy_exists( $tax ) ) {
			continue;
		}
		$vals = vawc_split_values( $v );
		if ( $vals ) {
			$attr_in[] = array( 'label' => wc_attribute_label( $tax ), 'tax' => $tax, 'values' => $vals );
		}
	}
	foreach ( $custom_left as $label => $v ) {
		$vals = vawc_split_values( $v );
		if ( ! $vals ) {
			continue;
		}
		$label = sanitize_text_field( $label );
		$tax   = vawc_ensure_global_attr( $label ); // нового атрибута ще немає — створюємо
		$attr_in[] = array( 'label' => $tax ? wc_attribute_label( $tax ) : $label, 'tax' => $tax, 'values' => $vals );
	}
	$is_var = $attr_in && ( ! empty( $rep['variation'] ) || vawc_truthy( isset( $d['variations'] ) ? $d['variations'] : '' ) );

	$product = $is_var ? new WC_Product_Variable() : new WC_Product_Simple();
	$product->set_status( '1' === get_option( 'vawc_draft', '1' ) ? 'draft' : 'publish' );
	$product->set_name( sanitize_text_field( $d['name'] ) );
	$price = isset( $d['price'] ) ? vawc_num( $d['price'] ) : '';
	$sale  = isset( $d['sale'] ) ? vawc_num( $d['sale'] ) : '';
	if ( ! $is_var ) {
		if ( '' !== $price ) {
			$product->set_regular_price( $price );
		}
		if ( '' !== $sale ) {
			$product->set_sale_price( $sale );
		}
		if ( isset( $d['stock'] ) && '' !== vawc_num( $d['stock'] ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (int) vawc_num( $d['stock'] ) );
		}
	}
	if ( isset( $d['weight'] ) && '' !== vawc_num( $d['weight'] ) ) {
		$product->set_weight( vawc_num( $d['weight'] ) );
	}
	if ( ! empty( $d['description'] ) ) {
		$product->set_description( wp_kses_post( $d['description'] ) );
	}
	if ( ! empty( $d['sku'] ) ) {
		$sku = sanitize_text_field( $d['sku'] );
		if ( wc_get_product_id_by_sku( $sku ) ) {
			$warn[] = vawc_t( 'Артикул уже існує — не збережено: ', 'SKU already exists — not saved: ' ) . $sku;
		} else {
			try { $product->set_sku( $sku ); } catch ( Exception $e ) { $warn[] = $e->getMessage(); }
		}
	}

	// Атрибути → WC_Product_Attribute; для варіацій готуємо осі.
	$wc_attrs = array();
	$axes     = array();
	$pos      = 0;
	foreach ( $attr_in as $a ) {
		$at = new WC_Product_Attribute();
		if ( $a['tax'] ) {
			$ids = vawc_term_ids( $a['values'], $a['tax'] );
			$at->set_id( wc_attribute_taxonomy_id_by_name( $a['tax'] ) );
			$at->set_name( $a['tax'] );
			$at->set_options( $ids );
			$opts = array();
			foreach ( $ids as $tid ) {
				$term = get_term( $tid, $a['tax'] );
				if ( $term && ! is_wp_error( $term ) ) {
					$opts[] = array( 'text' => $term->name, 'val' => $term->slug );
				}
			}
			$key = $a['tax'];
		} else {
			$at->set_id( 0 );
			$at->set_name( $a['label'] );
			$at->set_options( $a['values'] );
			$opts = array();
			foreach ( $a['values'] as $val ) {
				$opts[] = array( 'text' => $val, 'val' => $val );
			}
			$key = sanitize_title( $a['label'] );
		}
		$at->set_position( $pos++ );
		$at->set_visible( true );
		$at->set_variation( (bool) $is_var );
		$wc_attrs[]  = $at;
		$axes[]      = array( 'key' => $key, 'opts' => $opts );
	}
	// Бренд: таксономія product_brand (WooCommerce 9.6+) або глобальний атрибут «Бренд» (створюється автоматично)
	$brand = isset( $d['brand'] ) ? sanitize_text_field( $d['brand'] ) : '';
	if ( $brand && ! taxonomy_exists( 'product_brand' ) ) {
		$btax = vawc_ensure_global_attr( vawc_t( 'Бренд', 'Brand' ) );
		if ( $btax ) {
			$bt = new WC_Product_Attribute();
			$bt->set_id( wc_attribute_taxonomy_id_by_name( $btax ) );
			$bt->set_name( $btax );
			$bt->set_options( vawc_term_ids( array( $brand ), $btax ) );
		} else {
			$bt = new WC_Product_Attribute();
			$bt->set_id( 0 );
			$bt->set_name( vawc_t( 'Бренд', 'Brand' ) );
			$bt->set_options( array( $brand ) );
		}
		$bt->set_position( $pos++ );
		$bt->set_visible( true );
		$bt->set_variation( false );
		$wc_attrs[] = $bt;
	}
	if ( $wc_attrs ) {
		$product->set_attributes( $wc_attrs );
	}

	// Фото та автор
	$pid = $product->save();
	if ( ! $pid ) {
		return new WP_Error( 'save', vawc_t( 'Не вдалося створити товар', 'Could not create the product' ) );
	}
	if ( isset( $d['__author'] ) && '' !== trim( (string) $d['__author'] ) ) {
		$resolved_author = vawc_resolve_user_id( $d['__author'] );
		if ( $resolved_author > 0 ) {
			wp_update_post( array( 'ID' => $pid, 'post_author' => $resolved_author ) );
		} else {
			$warn[] = vawc_t( 'Користувача не знайдено (призначено поточного): ', 'User not found (assigned current): ' ) . sanitize_text_field( $d['__author'] );
		}
	}
	$aids = array_merge( vawc_save_images( $pid, $imgs ), vawc_resolve_or_sideload_images( $pid, $urls, $warn, $img_opts ) );
	if ( $aids ) {
		$product->set_image_id( $aids[0] );
		if ( count( $aids ) > 1 ) {
			$product->set_gallery_image_ids( array_slice( $aids, 1 ) );
		}
		$product->save();
	}

	// Категорії, мітки, бренд
	if ( ! empty( $d['category'] ) ) {
		$tids = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $d['category'] ) ) ) as $path ) {
			$t = vawc_term_path( $path, 'product_cat' );
			if ( $t ) {
				$tids[] = $t;
			}
		}
		if ( $tids ) {
			wp_set_object_terms( $pid, $tids, 'product_cat' );
		}
	}
	if ( ! empty( $d['tags'] ) ) {
		$tids = vawc_term_ids( vawc_split_values( $d['tags'] ), 'product_tag' );
		if ( $tids ) {
			wp_set_object_terms( $pid, $tids, 'product_tag' );
		}
	}
	if ( $brand && taxonomy_exists( 'product_brand' ) ) {
		$tids = vawc_term_ids( array( $brand ), 'product_brand' );
		if ( $tids ) {
			wp_set_object_terms( $pid, $tids, 'product_brand' );
		}
	}

	// Варіації
	$nvar = 0;
	if ( $is_var ) {
		$wanted = array(); // підпис => [sel, price, stock, sku]
		if ( vawc_truthy( isset( $d['variations'] ) ? $d['variations'] : '' ) ) {
			foreach ( vawc_combos( $axes ) as $c ) {
				ksort( $c );
				$wanted[ wp_json_encode( $c ) ] = array( $c, $price, isset( $d['stock'] ) ? vawc_num( $d['stock'] ) : '', '' );
			}
		}
		foreach ( (array) $rep['variation'] as $line ) {
			list( $sel, $vp, $vs, $vk ) = vawc_parse_variation_line( $line, $axes );
			if ( ! $sel ) {
				$warn[] = vawc_t( 'Варіацію не розпізнано: ', 'Variation not recognized: ' ) . $line;
				continue;
			}
			ksort( $sel );
			$sig = wp_json_encode( $sel );
			$old = isset( $wanted[ $sig ] ) ? $wanted[ $sig ] : array( $sel, $price, '', '' );
			$wanted[ $sig ] = array( $sel, '' !== $vp ? $vp : $old[1], '' !== $vs ? $vs : $old[2], $vk ? $vk : $old[3] );
		}
		foreach ( $wanted as $w ) {
			list( $sel, $vp, $vs, $vk ) = $w;
			$v    = new WC_Product_Variation();
			$v->set_parent_id( $pid );
			$attrs = array();
			foreach ( $axes as $ai => $ax ) {
				$attrs[ $ax['key'] ] = isset( $sel[ $ai ] ) ? $ax['opts'][ $sel[ $ai ] ]['val'] : '';
			}
			$v->set_attributes( $attrs );
			$v->set_status( 'publish' );
			if ( '' !== $vp ) {
				$v->set_regular_price( $vp );
				if ( '' !== $sale && (float) vawc_num( $vp ) === (float) vawc_num( $price ) && (float) vawc_num( $sale ) < (float) vawc_num( $vp ) ) {
					$v->set_sale_price( $sale );
				}
			}
			if ( '' !== $vs ) {
				$v->set_manage_stock( true );
				$v->set_stock_quantity( (int) $vs );
			}
			if ( $vk && ! wc_get_product_id_by_sku( $vk ) ) {
				try { $v->set_sku( $vk ); } catch ( Exception $e ) { $warn[] = $e->getMessage(); }
			}
			$v->save();
			$nvar++;
		}
		WC_Product_Variable::sync( $pid );
		wc_delete_product_transients( $pid );
	}

	vawc_apply_seo_and_custom_meta( $pid, $d );
	return array(
		'id'         => $pid,
		'title'      => $product->get_name(),
		'edit'       => get_edit_post_link( $pid, 'raw' ),
		'variations' => $nvar,
		'warnings'   => $warn,
	);
}


/** Оновлення існуючого товару WooCommerce (за ID або SKU). */
function vawc_update_item( $pid, $p, $urls = array(), $img_opts = array() ) {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return new WP_Error( 'wc', vawc_t( 'WooCommerce не активний', 'WooCommerce is not active' ) );
	}
	$pid     = absint( $pid );
	$product = $pid ? wc_get_product( $pid ) : null;
	if ( ! $product ) {
		return new WP_Error( 'not_found', vawc_t( 'Товар не знайдено', 'Product not found' ) );
	}
	$d    = $p['data'];
	$warn = array();
	if ( ! empty( $d['name'] ) ) {
		$product->set_name( sanitize_text_field( $d['name'] ) );
	}
	if ( isset( $d['description'] ) && '' !== $d['description'] ) {
		$product->set_description( wp_kses_post( $d['description'] ) );
	}
	if ( ! $product->is_type( 'variable' ) ) {
		if ( isset( $d['price'] ) && '' !== vawc_num( $d['price'] ) ) {
			$product->set_regular_price( vawc_num( $d['price'] ) );
		}
		if ( isset( $d['sale'] ) && '' !== $d['sale'] ) {
			$sval = vawc_num( $d['sale'] );
			if ( '' !== $sval ) {
				$product->set_sale_price( $sval );
			}
		}
		if ( isset( $d['stock'] ) && '' !== vawc_num( $d['stock'] ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (int) vawc_num( $d['stock'] ) );
		}
	}
	if ( isset( $d['weight'] ) && '' !== vawc_num( $d['weight'] ) ) {
		$product->set_weight( vawc_num( $d['weight'] ) );
	}
	if ( ! empty( $d['sku'] ) ) {
		$sku = sanitize_text_field( $d['sku'] );
		if ( $sku !== $product->get_sku() ) {
			$other = (int) wc_get_product_id_by_sku( $sku );
			if ( $other && $other !== $pid ) {
				$warn[] = vawc_t( 'Артикул уже належить іншому товару — не змінено: ', 'SKU belongs to another product — unchanged: ' ) . $sku;
			} else {
				try { $product->set_sku( $sku ); } catch ( Exception $e ) { $warn[] = $e->getMessage(); }
			}
		}
	}
	// Атрибути: оновлюємо передані в CSV, зберігаючи інші наявні
	$attr_updates = array();
	foreach ( $d as $k => $v ) {
		if ( 0 !== strpos( $k, 'attr:' ) || '' === trim( (string) $v ) ) {
			continue;
		}
		$slug = substr( $k, 5 );
		$tax  = wc_attribute_taxonomy_name( $slug );
		if ( ! taxonomy_exists( $tax ) ) {
			continue;
		}
		$vals = vawc_split_values( $v );
		if ( $vals ) {
			$attr_updates[ $tax ] = $vals;
		}
	}
	$brand = isset( $d['brand'] ) ? sanitize_text_field( $d['brand'] ) : '';
	if ( $brand && ! taxonomy_exists( 'product_brand' ) ) {
		$btax = vawc_ensure_global_attr( vawc_t( 'Бренд', 'Brand' ) );
		if ( $btax ) {
			$attr_updates[ $btax ] = array( $brand );
		}
	}
	if ( $attr_updates ) {
		$existing_attrs = $product->get_attributes();
		$pos            = count( $existing_attrs );
		foreach ( $attr_updates as $tax => $vals ) {
			$ids = vawc_term_ids( $vals, $tax );
			if ( isset( $existing_attrs[ $tax ] ) && is_object( $existing_attrs[ $tax ] ) ) {
				$existing_attrs[ $tax ]->set_options( $ids );
			} else {
				$at = new WC_Product_Attribute();
				$at->set_id( wc_attribute_taxonomy_id_by_name( $tax ) );
				$at->set_name( $tax );
				$at->set_options( $ids );
				$at->set_position( $pos++ );
				$at->set_visible( true );
				$at->set_variation( $product->is_type( 'variable' ) );
				$existing_attrs[ $tax ] = $at;
			}
		}
		$product->set_attributes( $existing_attrs );
	}
	// Фото (URL, відносні шляхи, ID або назви файлів із медіатеки)
	if ( ! empty( $urls ) ) {
		$clean_refs = array_values( array_filter( array_map( function ( $u ) {
			return trim( (string) $u, " \t\n\r\0\x0B\"'" );
		}, (array) $urls ) ) );
		if ( $clean_refs ) {
			$cur_urls = vawc_product_image_urls( $product );
			if ( $clean_refs !== $cur_urls ) {
				$aids = vawc_resolve_or_sideload_images( $pid, $clean_refs, $warn, $img_opts );
				if ( $aids ) {
					$product->set_image_id( $aids[0] );
					$product->set_gallery_image_ids( count( $aids ) > 1 ? array_slice( $aids, 1 ) : array() );
				}
			}
		}
	}
	$product->save();
	if ( isset( $d['__author'] ) && '' !== trim( (string) $d['__author'] ) ) {
		$resolved_author = vawc_resolve_user_id( $d['__author'] );
		if ( $resolved_author > 0 ) {
			$post = get_post( $pid );
			if ( $post && (int) $post->post_author !== $resolved_author ) {
				wp_update_post( array( 'ID' => $pid, 'post_author' => $resolved_author ) );
			}
		} else {
			$warn[] = vawc_t( 'Користувача не знайдено (автора збережено): ', 'User not found (author kept): ' ) . sanitize_text_field( $d['__author'] );
		}
	}
	if ( ! empty( $d['category'] ) ) {
		$tids = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $d['category'] ) ) ) as $path ) {
			$t = vawc_term_path( $path, 'product_cat' );
			if ( $t ) {
				$tids[] = $t;
			}
		}
		if ( $tids ) {
			wp_set_object_terms( $pid, $tids, 'product_cat' );
		}
	}
	if ( ! empty( $d['tags'] ) ) {
		$tids = vawc_term_ids( vawc_split_values( $d['tags'] ), 'product_tag' );
		if ( $tids ) {
			wp_set_object_terms( $pid, $tids, 'product_tag' );
		}
	}
	if ( $brand && taxonomy_exists( 'product_brand' ) ) {
		$tids = vawc_term_ids( array( $brand ), 'product_brand' );
		if ( $tids ) {
			wp_set_object_terms( $pid, $tids, 'product_brand' );
		}
	}
	if ( function_exists( 'wc_delete_product_transients' ) ) {
		wc_delete_product_transients( $pid );
	}
	vawc_apply_seo_and_custom_meta( $pid, $d );
	return array(
		'id'       => $pid,
		'title'    => $product->get_name(),
		'edit'     => get_edit_post_link( $pid, 'raw' ),
		'updated'  => true,
		'warnings' => $warn,
	);
}
