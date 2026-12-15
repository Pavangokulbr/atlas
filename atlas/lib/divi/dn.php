<?php
/**
 * dn.php - Divi 5 native block builder (no custom CSS needed for layout/design).
 *
 * Load on the server with: require_once ATLAS_DN;   (a constant Atlas defines)
 * Every function returns a string of Divi 5 block markup; nest by concatenation.
 */
if ( ! defined( 'DN_JSON' ) ) {
	define( 'DN_JSON', JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/** Raw block: <!-- wp:divi/name {json} --> children <!-- /wp:divi/name --> (self-closing when no children). */
function dn_m( $name, $attrs = [], $children = null ) {
	$attrs['builderVersion'] = '5.0.0';
	$json                    = json_encode( $attrs, DN_JSON );
	if ( null === $children ) {
		return "<!-- wp:divi/$name $json /-->\n";
	}
	return "<!-- wp:divi/$name $json -->\n" . $children . "<!-- /wp:divi/$name -->\n";
}

/**
 * Breakpoint/state wrapper.
 * dn_bp('x')                                   => desktop only
 * dn_bp(['desktop'=>a,'tablet'=>b,'phone'=>c]) => responsive
 * Inside a value, key '@hover' => hover state:  dn_bp(['color'=>'#000','@hover'=>['color'=>'#f00']])
 */
function dn_bp( $v ) {
	$bps = [ 'desktop', 'tablet', 'phone', 'tabletWide', 'phoneWide', 'widescreen', 'ultraWide' ];
	$map = ( is_array( $v ) && array_intersect( array_keys( $v ), $bps ) ) ? $v : [ 'desktop' => $v ];
	$out = [];
	foreach ( $map as $bp => $val ) {
		$hover = null;
		if ( is_array( $val ) && array_key_exists( '@hover', $val ) ) {
			$hover = $val['@hover'];
			unset( $val['@hover'] );
		}
		$node = [ 'value' => $val ];
		if ( null !== $hover ) {
			$node['hover'] = $hover;
		}
		$out[ $bp ] = $node;
	}
	return $out;
}

/** Global colour variable: dn_c('lp-brand') => $variable(...)$  (needs dn_define_colors first, or a built-in gcid-*). */
function dn_c( $slug ) {
	$id = 0 === strpos( $slug, 'gcid-' ) ? $slug : 'gcid-' . $slug;
	return '$variable({"type":"color","value":{"name":"' . $id . '","settings":{}}})$';
}

/** Register/overwrite global colours: dn_define_colors(['lp-brand'=>'#5b5bf0', ...], 'Lumen'). */
function dn_define_colors( $colors, $prefix = '' ) {
	$all = ET\Builder\Packages\GlobalData\GlobalData::get_global_colors();
	$now = gmdate( 'Y-m-d\TH:i:s.000\Z' );
	foreach ( $colors as $slug => $hex ) {
		$all[ 'gcid-' . $slug ] = [
			'color'       => $hex,
			'label'       => trim( $prefix . ' ' . $slug ),
			'lastUpdated' => $now,
			'status'      => 'active',
			'usedInPosts' => [],
		];
	}
	ET\Builder\Packages\GlobalData\GlobalData::set_global_colors( $all );
}

/** Sides helper: dn_sides(top,right,bottom,left) | dn_sides(v,h) | dn_sides(all). null = skip. */
function dn_sides( $a, $b = null, $c = null, $d = null ) {
	if ( null === $b ) {
		$b = $c = $d = $a;
	} elseif ( null === $c ) {
		$c = $a;
		$d = $b;
	}
	return array_filter( [ 'top' => $a, 'right' => $b, 'bottom' => $c, 'left' => $d ], function ( $x ) {
		return null !== $x;
	} );
}

function dn_radius( $px ) {
	return [ 'topLeft' => $px, 'topRight' => $px, 'bottomRight' => $px, 'bottomLeft' => $px, 'sync' => 'on' ];
}

/**
 * Module options -> `module` attribute.
 * Keys: class, label, and any decoration group (layout, spacing, sizing, background, border, boxShadow,
 * position, sticky, zIndex, transform, animation, overflow, transition, filters, disabledOn).
 * Extra: 'advanced' => [group => value] for module.advanced.* (e.g. text orientation, link).
 */
function dn_mod( $o = [] ) {
	$mod = [];
	$dec = [];
	$list = [];
	if ( isset( $o['class'] ) ) {
		$list[] = [ 'id' => 'c', 'name' => 'class', 'value' => $o['class'], 'adminLabel' => 'class', 'targetElement' => 'main' ];
		unset( $o['class'] );
	}
	if ( isset( $o['id'] ) ) { // anchor id, e.g. for #start links
		$list[] = [ 'id' => 'i', 'name' => 'id', 'value' => $o['id'], 'adminLabel' => 'id', 'targetElement' => 'main' ];
		unset( $o['id'] );
	}
	if ( $list ) {
		$dec['attributes'] = dn_bp( [ 'attributes' => $list ] );
	}
	if ( isset( $o['label'] ) ) {
		$mod['meta'] = [ 'adminLabel' => dn_bp( $o['label'] ) ];
		unset( $o['label'] );
	}
	if ( isset( $o['advanced'] ) ) {
		foreach ( $o['advanced'] as $k => $v ) {
			$mod['advanced'][ $k ] = dn_bp( $v );
		}
		unset( $o['advanced'] );
	}
	foreach ( $o as $k => $v ) {
		$dec[ $k ] = dn_bp( $v );
	}
	if ( $dec ) {
		$mod['decoration'] = $dec;
	}
	return $mod;
}

/** Font group value -> element decoration: dn_font(['size'=>'18px','weight'=>'600','color'=>dn_c('ink'),'textAlign'=>'center']) */
function dn_font( $f ) {
	return [ 'font' => [ 'font' => dn_bp( $f ) ] ];
}

/* ---------- structure ---------- */

function dn_section( $children, $o = [] ) {
	return dn_m( 'section', [ 'module' => dn_mod( $o ) ], $children );
}

/** $struct like '4_4' or '8_24,8_24,8_24'. Divi default row is width 80% / max 1080px - override via sizing. */
function dn_row( $children, $struct = '4_4', $o = [] ) {
	$mod                                = dn_mod( $o );
	$mod['advanced']['columnStructure'] = dn_bp( $struct );
	return dn_m( 'row', [ 'module' => $mod ], $children );
}

function dn_col( $children, $type = '4_4', $o = [] ) {
	$mod                     = dn_mod( $o );
	$mod['advanced']['type'] = dn_bp( $type );
	return dn_m( 'column', [ 'module' => $mod ], $children );
}

/** Group = layout container. Pass 'layout' => ['display'=>'flex'|'grid', ...]. */
function dn_group( $children, $o = [] ) {
	return dn_m( 'group', [ 'module' => dn_mod( $o ) ], $children );
}

/* ---------- elements ---------- */

function dn_heading( $text, $o = [], $font = [], $level = 'h2' ) {
	$font['headingLevel'] = $level;
	return dn_m( 'heading', [
		'module' => dn_mod( $o ),
		'title'  => [ 'innerContent' => dn_bp( $text ), 'decoration' => dn_font( $font ) ],
	] );
}

function dn_text( $html, $o = [], $font = [] ) {
	$a = [ 'module' => dn_mod( $o ), 'content' => [ 'innerContent' => dn_bp( $html ) ] ];
	if ( $font ) {
		$a['content']['decoration'] = dn_font( $font );
	}
	return dn_m( 'text', $a );
}

/**
 * Button. $o = module options (padding/margin/boxShadow/class go HERE).
 * $style = ['bg'=>, 'font'=>[...], 'border'=>[...], 'radius'=>px] applied to button.decoration.*
 */
function dn_button( $text, $url = '#', $o = [], $style = [] ) {
	$dec = [ 'button' => dn_bp( [ 'enable' => 'on', 'icon' => [ 'enable' => 'off' ] ] ) ]; // icon off removes the ETmodules "5" arrow glyph
	if ( isset( $style['font'] ) ) {
		$dec['font'] = [ 'font' => dn_bp( $style['font'] ) ];
	}
	if ( isset( $style['bg'] ) ) {
		$dec['background'] = dn_bp( is_array( $style['bg'] ) ? $style['bg'] : [ 'color' => $style['bg'] ] );
	}
	$border = $style['border'] ?? [];
	if ( isset( $style['radius'] ) ) {
		$border['radius'] = dn_radius( $style['radius'] );
	}
	if ( $border ) {
		$dec['border'] = dn_bp( $border );
	}
	return dn_m( 'button', [
		'module' => dn_mod( $o ),
		'button' => [ 'innerContent' => dn_bp( [ 'text' => $text, 'linkUrl' => $url ] ), 'decoration' => $dec ],
	] );
}

/** Blurb: title MUST be {text:...}. $icon = unicode string like '&#xe0f8;' or ['src'=>url]. */
function dn_blurb( $title, $body, $icon = null, $o = [] ) {
	$a = [
		'module'  => dn_mod( $o ),
		'title'   => [ 'innerContent' => dn_bp( [ 'text' => $title ] ) ],
		'content' => [ 'innerContent' => dn_bp( $body ) ],
	];
	if ( is_array( $icon ) ) {
		$a['imageIcon'] = [ 'innerContent' => dn_bp( [ 'src' => $icon['src'], 'useIcon' => 'off' ] ) ];
	} elseif ( $icon ) {
		$a['imageIcon'] = [ 'innerContent' => dn_bp( [ 'useIcon' => 'on', 'icon' => [ 'unicode' => $icon, 'type' => 'divi', 'weight' => '400' ] ] ) ];
	}
	return dn_m( 'blurb', $a );
}

function dn_image( $src, $alt = '', $o = [] ) {
	return dn_m( 'image', [ 'module' => dn_mod( $o ), 'image' => [ 'innerContent' => dn_bp( [ 'src' => $src, 'alt' => $alt ] ) ] ] );
}

function dn_code( $html, $o = [] ) {
	return dn_m( 'code', [ 'module' => dn_mod( $o ), 'content' => [ 'innerContent' => dn_bp( $html ) ] ] );
}

function dn_divider( $o = [] ) {
	return dn_m( 'divider', [ 'module' => dn_mod( $o ) ] );
}

/* ---------- page plumbing ---------- */

function dn_wrap( $inner ) {
	return "<!-- wp:divi/placeholder -->\n" . $inner . "<!-- /wp:divi/placeholder -->";
}

/** Validate with Atlas's shared validator (JSON, balance, Divi hierarchy). Returns [] when OK. */
function dn_validate( $markup ) {
	if ( function_exists( 'Atlas\Blocks\validate' ) ) {
		return \Atlas\Blocks\validate( (string) $markup )['problems'];
	}
	$err = [];
	preg_match_all( '/<!-- wp:divi\/([a-z\-]+) (\{.*?\}) (\/)?-->/', $markup, $mm, PREG_SET_ORDER );
	foreach ( $mm as $x ) {
		if ( null === json_decode( $x[2] ) ) {
			$err[] = 'bad JSON in ' . $x[1];
		}
	}
	$open  = preg_match_all( '/<!-- wp:divi\/(?!placeholder)[a-z\-]+ \{(?:(?!-->).)*\} -->/', $markup );
	$close = preg_match_all( '/<!-- \/wp:divi\/(?!placeholder)/', $markup );
	if ( $open !== $close ) {
		$err[] = "open $open != close $close";
	}
	return $err;
}

/** Create or update a Divi 5 page by slug. Returns post ID. */
function dn_page( $title, $slug, $markup, $template = 'page-template-blank.php', $status = 'publish' ) {
	$errs = dn_validate( $markup );
	if ( $errs ) {
		throw new Exception( implode( '; ', $errs ) );
	}
	$ex   = get_page_by_path( $slug );
	$args = [ 'post_title' => $title, 'post_name' => $slug, 'post_type' => 'page', 'post_status' => $status, 'post_content' => wp_slash( $markup ) ];
	if ( $ex ) {
		$args['ID'] = $ex->ID;
		$id         = wp_update_post( $args );
	} else {
		$id = wp_insert_post( $args );
	}
	foreach ( [ '_et_pb_use_builder' => 'on', '_et_pb_use_divi_5' => 'on', '_et_pb_built_for_post_type' => 'page', '_wp_page_template' => $template, '_et_pb_page_layout' => 'et_no_sidebar' ] as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	if ( class_exists( 'ET_Core_PageResource' ) ) {
		ET_Core_PageResource::remove_static_resources( 'all', 'all' );
	}
	return $id;
}

/** Render check: confirms the markup renders without a PHP error. */
function dn_render_check( $markup ) {
	try {
		$h = apply_filters( 'the_content', $markup );
		return [ 'ok' => true, 'len' => strlen( $h ), 'text' => substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $h ) ) ), 0, 200 ) ];
	} catch ( Throwable $e ) {
		return [ 'ok' => false, 'error' => $e->getMessage() ];
	}
}

/** Generated page CSS, one rule per line, optionally filtered by substring (e.g. 'et_pb_group_3'). */
function dn_css( $slug, $filter = '' ) {
	$r = wp_remote_get( home_url( "/$slug/?nc=" . mt_rand() ), [ 'timeout' => 30, 'sslverify' => false ] );
	$b = wp_remote_retrieve_body( $r );
	preg_match_all( '/<style[^>]*>(.*?)<\/style>/s', $b, $mm ); // small pages inline rules in #et-critical-inline-css
	if ( preg_match_all( '/href=["\']([^"\']*et-cache[^"\']*\.css[^"\']*)["\']/', $b, $lk ) ) { // bigger pages use a cached et-core-unified file
		foreach ( array_unique( $lk[1] ) as $href ) {
			$mm[1][] = wp_remote_retrieve_body( wp_remote_get( html_entity_decode( $href ), [ 'timeout' => 30, 'sslverify' => false ] ) );
		}
	}
	$css = str_replace( '}', "}\n", implode( "\n", $mm[1] ) );
	$out = [];
	foreach ( explode( "\n", $css ) as $l ) {
		if ( '' !== trim( $l ) && ( '' === $filter || ( '/' === $filter[0] ? preg_match( $filter, $l ) : false !== strpos( $l, $filter ) ) ) ) {
			$out[] = trim( $l );
		}
	}
	return $out;
}

/** Discover attribute paths for any module from Divi's own metadata: dn_paths('blurb'). */
function dn_paths( $module ) {
	$m    = include get_template_directory() . '/includes/builder-5/server/_all_modules_metadata.php';
	$out  = [];
	$walk = function ( $x ) use ( &$walk, &$out ) {
		if ( ! is_array( $x ) ) {
			return;
		}
		if ( isset( $x['attrName'] ) ) {
			$out[ $x['attrName'] . ( isset( $x['subName'] ) ? '.' . $x['subName'] : '' ) ] = 1;
		}
		foreach ( $x as $v ) {
			$walk( $v );
		}
	};
	$walk( $m[ $module ]['attributes'] ?? [] );
	return array_keys( $out );
}
