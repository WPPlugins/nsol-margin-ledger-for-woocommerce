<?php
/**
 * Rendering helpers shared by the admin pages. All output is escaped.
 *
 * @package NSOLMarginLedger
 */

namespace NSOL\MarginLedger\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class View
 */
class View {

	/**
	 * Format an amount in a currency (default: store currency).
	 *
	 * @param float|null  $amount   Amount.
	 * @param string|null $currency Currency code.
	 * @return string Plain text (no HTML).
	 */
	public static function money( ?float $amount, ?string $currency = null ): string {
		if ( null === $amount ) {
			return '—';
		}
		$text = html_entity_decode( wp_strip_all_tags( wc_price( $amount, [ 'currency' => $currency ? $currency : get_woocommerce_currency() ] ) ), ENT_QUOTES, 'UTF-8' );
		// Right-to-left symbols (e.g. ؋, ﷼, د.إ) would otherwise be reordered by the
		// browser and appear on the wrong side of the number. Left-to-right marks
		// keep the order WooCommerce's currency position setting asks for.
		$symbol = html_entity_decode( get_woocommerce_currency_symbol( $currency ? $currency : get_woocommerce_currency() ), ENT_QUOTES, 'UTF-8' );
		if ( '' !== $symbol && preg_match( '/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $symbol ) ) {
			$text = "\u{200E}" . str_replace( $symbol, $symbol . "\u{200E}", $text );
		}
		return $text;
	}

	/**
	 * Format a percentage.
	 *
	 * @param float|null $value Value.
	 * @return string
	 */
	public static function pct( ?float $value ): string {
		return null === $value ? '—' : number_format_i18n( $value, 1 ) . '%';
	}

	/**
	 * Percentage change between two values (null when there is no base).
	 *
	 * @param float $current  Current.
	 * @param float $previous Previous.
	 * @return float|null
	 */
	public static function change( float $current, float $previous ): ?float {
		if ( abs( $previous ) < 0.00001 ) {
			return null;
		}
		return ( $current - $previous ) / abs( $previous ) * 100;
	}

	/**
	 * Inline SVG icon (stroke icons, 20×20). Decorative: aria-hidden.
	 *
	 * @param string $name Icon name.
	 * @return string
	 */
	public static function icon( string $name ): string {
		$paths = [
			'logo'     => '<path d="M3 17l5-5 4 4 8-8"/><path d="M15 8h5v5"/>',
			'revenue'  => '<path d="M12 3v18"/><path d="M17 7.5c0-1.9-2.2-3-5-3s-5 1.1-5 3 2.2 2.6 5 3.2 5 1.4 5 3.3-2.2 3-5 3-5-1.1-5-3"/>',
			'profit'   => '<path d="M3 17l5-5 4 4 8-8"/><path d="M15 8h5v5"/>',
			'margin'   => '<circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/><path d="M19 5L5 19"/>',
			'orders'   => '<path d="M5 7h14l-1.2 11.1a2 2 0 0 1-2 1.9H8.2a2 2 0 0 1-2-1.9z"/><path d="M9 7V5.5a3 3 0 0 1 6 0V7"/>',
			'aov'      => '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18"/>',
			'refund'   => '<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
			'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14a6 6 0 0 1 3.5 6"/>',
			'box'      => '<path d="M21 8l-9-5-9 5 9 5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
			'alert'    => '<path d="M12 3l9.5 17h-19z"/><path d="M12 10v4"/><path d="M12 17.5v.01"/>',
			'check'    => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/>',
			'circle'   => '<circle cx="12" cy="12" r="9"/>',
			'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
			'download' => '<path d="M12 4v11"/><path d="M7 10l5 5 5-5"/><path d="M5 20h14"/>',
			'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
			'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8v.01"/>',
			'empty'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 14h5l1.5 2h5L16 14h5"/>',
		];
		return '<svg class="nsolml-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( $paths[ $name ] ?? $paths['info'] ) . '</svg>';
	}

	/**
	 * Open the page: app bar, page header, optional date filter.
	 *
	 * @param string $title       Page title.
	 * @param string $description Page description.
	 * @param bool   $date_filter Show the date filter.
	 * @param array  $range       Range from ReportData::range_from_request().
	 * @param string $actions     Optional pre-escaped HTML for header actions.
	 * @return void
	 */
	public static function open( string $title, string $description = '', bool $date_filter = false, array $range = [], string $actions = '' ): void {
		echo '<div class="wrap nsolml-app">';
		echo '<div class="nsolml-appbar"><span class="nsolml-brand">' . self::icon( 'logo' ) . '<span>' . esc_html( \NSOL\MarginLedger\Core\Branding::get_short_name() ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		echo '<nav class="nsolml-appbar-links" aria-label="' . esc_attr__( 'Quick links', 'nsol-margin-ledger-for-woocommerce' ) . '">';
		foreach ( [ 'nsolml-overview' => __( 'Overview', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml-costs' => __( 'Costs', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml-settings' => __( 'Settings', 'nsol-margin-ledger-for-woocommerce' ) ] as $slug => $label ) {
			echo '<a href="' . esc_url( self::url( $slug ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav></div>';

		echo '<div class="nsolml-head"><div class="nsolml-head-text"><h1 class="nsolml-title">' . esc_html( $title ) . '</h1>';
		if ( $description ) {
			echo '<p class="nsolml-sub">' . esc_html( $description ) . '</p>';
		}
		echo '</div><div class="nsolml-head-actions">';
		if ( $date_filter ) {
			self::date_filter( $range );
		}
		echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by callers.
		echo '</div></div>';
		// Core moves other plugins' admin notices to just after this marker.
		echo '<hr class="wp-header-end">';
		self::flash();
	}

	/**
	 * Close the page wrapper.
	 *
	 * @return void
	 */
	public static function close(): void {
		$credit = \NSOL\MarginLedger\Core\Branding::get_footer_credit();
		if ( '' !== $credit ) {
			echo '<p class="nsolml-foot">' . esc_html( $credit ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Date range control: quick presets plus a custom range (GET form).
	 *
	 * @param array $range Range.
	 * @return void
	 */
	public static function date_filter( array $range ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filter state.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
		echo '<form method="get" class="nsolml-range" data-nsolml-range>';
		echo '<input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
		foreach ( [ 'tab', 'orderby', 'segment' ] as $keep ) {
			if ( isset( $_GET[ $keep ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
				echo '<input type="hidden" name="' . esc_attr( $keep ) . '" value="' . esc_attr( sanitize_key( wp_unslash( $_GET[ $keep ] ) ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
			}
		}
		// phpcs:enable
		echo '<span class="nsolml-range-icon">' . self::icon( 'calendar' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		echo '<label class="screen-reader-text" for="nsolml-range-select">' . esc_html__( 'Date range', 'nsol-margin-ledger-for-woocommerce' ) . '</label>';
		echo '<select id="nsolml-range-select" name="range" data-nsolml-range-select>';
		foreach ( ReportData::presets() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $range['preset'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<span class="nsolml-custom"' . ( 'custom' === $range['preset'] ? '' : ' hidden' ) . ' data-nsolml-custom>';
		echo '<label class="screen-reader-text" for="nsolml-range-start">' . esc_html__( 'Start date', 'nsol-margin-ledger-for-woocommerce' ) . '</label><input id="nsolml-range-start" type="date" name="start" value="' . esc_attr( $range['start'] ) . '" max="' . esc_attr( current_time( 'Y-m-d' ) ) . '">';
		echo '<span aria-hidden="true">–</span>';
		echo '<label class="screen-reader-text" for="nsolml-range-end">' . esc_html__( 'End date', 'nsol-margin-ledger-for-woocommerce' ) . '</label><input id="nsolml-range-end" type="date" name="end" value="' . esc_attr( $range['end'] ) . '" max="' . esc_attr( current_time( 'Y-m-d' ) ) . '">';
		echo '<button class="button">' . esc_html__( 'Apply', 'nsol-margin-ledger-for-woocommerce' ) . '</button></span>';
		echo '<span class="nsolml-range-label">' . esc_html( self::date( $range['start'] ) . ( $range['start'] !== $range['end'] ? ' – ' . self::date( $range['end'] ) : '' ) ) . '</span>';
		echo '</form>';
	}

	/**
	 * Localized date.
	 *
	 * @param string $ymd Y-m-d.
	 * @return string
	 */
	public static function date( string $ymd ): string {
		$ts = strtotime( $ymd . ' 12:00:00' );
		return $ts ? date_i18n( get_option( 'date_format' ), $ts ) : $ymd;
	}

	/**
	 * Result message after a form post (set via query arg).
	 *
	 * @return void
	 */
	public static function flash(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only message code.
		if ( empty( $_GET['nsolml_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
			return;
		}
		$code  = sanitize_key( wp_unslash( $_GET['nsolml_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
		$error = ! empty( $_GET['nsolml_err'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
		// phpcs:enable
		$messages = Actions::messages();
		if ( isset( $messages[ $code ] ) ) {
			echo '<div class="notice ' . ( $error ? 'notice-error' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html( $messages[ $code ] ) . '</p></div>';
		}
	}

	/**
	 * KPI cards.
	 *
	 * @param array<int, array{label: string, value: string, change?: float|null, note?: string, tone?: string, invert?: bool, icon?: string, spark?: float[]}> $cards Cards.
	 * @return void
	 */
	public static function kpis( array $cards ): void {
		echo '<div class="nsolml-kpis">';
		foreach ( $cards as $c ) {
			$tone = $c['tone'] ?? '';
			echo '<div class="nsolml-kpi' . ( $tone ? ' nsolml-kpi--' . esc_attr( $tone ) : '' ) . '">';
			echo '<div class="nsolml-kpi-top"><span class="nsolml-kpi-label">' . esc_html( $c['label'] ) . '</span>';
			if ( ! empty( $c['icon'] ) ) {
				echo '<span class="nsolml-kpi-icon">' . self::icon( $c['icon'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
			}
			echo '</div><div class="nsolml-kpi-value">' . esc_html( $c['value'] ) . '</div>';
			if ( array_key_exists( 'change', $c ) ) {
				$ch = $c['change'];
				if ( null === $ch ) {
					echo '<div class="nsolml-kpi-change">' . esc_html__( 'No data for the previous period', 'nsol-margin-ledger-for-woocommerce' ) . '</div>';
				} else {
					$good = ( ( $ch >= 0 ) xor ! empty( $c['invert'] ) );
					/* translators: %s: percentage change */
					$text = sprintf( __( '%s vs previous period', 'nsol-margin-ledger-for-woocommerce' ), ( $ch >= 0 ? '+' : '−' ) . number_format_i18n( abs( $ch ), 1 ) . '%' );
					echo '<div class="nsolml-kpi-change"><span class="nsolml-delta ' . ( $good ? 'is-up' : 'is-down' ) . '">' . esc_html( $text ) . '</span></div>';
				}
			}
			if ( ! empty( $c['spark'] ) && count( $c['spark'] ) > 1 ) {
				echo self::sparkline( $c['spark'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numeric SVG.
			}
			if ( ! empty( $c['note'] ) ) {
				echo '<div class="nsolml-kpi-note">' . esc_html( $c['note'] ) . '</div>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Tiny trend line.
	 *
	 * @param float[] $values Values.
	 * @return string
	 */
	private static function sparkline( array $values ): string {
		$values = array_values( array_map( 'floatval', $values ) );
		$n      = count( $values );
		$max    = max( $values );
		$min    = min( $values );
		if ( $max === $min ) {
			$max = $min + 1;
		}
		$pts = [];
		foreach ( $values as $i => $v ) {
			$pts[] = round( $i / ( $n - 1 ) * 100, 2 ) . ',' . round( 28 - ( $v - $min ) / ( $max - $min ) * 26, 2 );
		}
		return '<svg class="nsolml-spark" viewBox="0 0 100 30" preserveAspectRatio="none" aria-hidden="true"><polyline points="' . esc_attr( implode( ' ', $pts ) ) . '"/></svg>';
	}

	/**
	 * Open a card.
	 *
	 * @param string $title Title.
	 * @param string $extra Optional pre-escaped HTML on the right of the header.
	 * @param string $class Extra CSS class.
	 * @return void
	 */
	public static function card_open( string $title, string $extra = '', string $class = '' ): void {
		echo '<section class="nsolml-card' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '">';
		if ( '' !== $title || '' !== $extra ) {
			echo '<div class="nsolml-card-head"><h2>' . esc_html( $title ) . '</h2>' . $extra . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is built from escaped parts by callers.
		}
		echo '<div class="nsolml-card-body">';
	}

	/**
	 * Close a card.
	 *
	 * @return void
	 */
	public static function card_close(): void {
		echo '</div></section>';
	}

	/**
	 * Notice banner.
	 *
	 * @param string $type       info|warning|error|success.
	 * @param string $message    Text.
	 * @param string $link       Optional URL.
	 * @param string $link_label Link label.
	 * @return void
	 */
	public static function banner( string $type, string $message, string $link = '', string $link_label = '' ): void {
		$icon = [ 'warning' => 'alert', 'error' => 'alert', 'success' => 'check' ][ $type ] ?? 'info';
		echo '<div class="nsolml-banner nsolml-banner--' . esc_attr( $type ) . '" role="' . ( 'error' === $type ? 'alert' : 'status' ) . '">' . self::icon( $icon ) . '<div>' . esc_html( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		if ( $link ) {
			echo ' <a href="' . esc_url( $link ) . '">' . esc_html( $link_label ) . ' →</a>';
		}
		echo '</div></div>';
	}

	/**
	 * Empty state with an optional call to action.
	 *
	 * @param string $message   Message.
	 * @param string $cta_url   Optional button URL.
	 * @param string $cta_label Button label.
	 * @return void
	 */
	public static function empty_state( string $message, string $cta_url = '', string $cta_label = '' ): void {
		echo '<div class="nsolml-empty">' . self::icon( 'empty' ) . '<p>' . esc_html( $message ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		if ( $cta_url ) {
			echo '<a class="button" href="' . esc_url( $cta_url ) . '">' . esc_html( $cta_label ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Data table. Cells are escaped unless the column is marked 'html'.
	 * Columns marked 'num' sort numerically; pass a raw value with key "{col}__sort".
	 *
	 * @param array<string, string|array{label: string, num?: bool, html?: bool, nosort?: bool}> $columns key => label.
	 * @param array<int, array<string, mixed>>                                                 $rows    Rows.
	 * @param string                                                                           $empty   Empty message.
	 * @return void
	 */
	public static function table( array $columns, array $rows, string $empty = '' ): void {
		if ( empty( $rows ) ) {
			self::empty_state( $empty ? $empty : __( 'No data for this period.', 'nsol-margin-ledger-for-woocommerce' ) );
			return;
		}
		$labels   = array_map( fn( $c ) => is_array( $c ) ? $c['label'] : $c, $columns );
		$headless = '' === implode( '', $labels );
		$sortable = count( $rows ) > 1 && ! $headless;
		echo '<div class="nsolml-table-scroll"><table class="nsolml-table' . ( $headless ? ' nsolml-table--plain' : '' ) . '"' . ( $sortable ? ' data-nsolml-sortable' : '' ) . '><thead' . ( $headless ? ' class="screen-reader-text"' : '' ) . '><tr>';
		foreach ( $columns as $col ) {
			$col  = is_array( $col ) ? $col : [ 'label' => $col ];
			$sort = $sortable && '' !== $col['label'] && empty( $col['nosort'] );
			echo '<th scope="col"' . ( ! empty( $col['num'] ) ? ' class="num"' : '' ) . ( $sort ? ' data-sort="' . ( ! empty( $col['num'] ) ? 'num' : 'text' ) . '" aria-sort="none"' : '' ) . '>';
			echo $sort ? '<button type="button" class="nsolml-sort">' . esc_html( $col['label'] ) . '</button>' : esc_html( $col['label'] );
			echo '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $columns as $key => $col ) {
				$col  = is_array( $col ) ? $col : [ 'label' => $col ];
				$cell = $row[ $key ] ?? '';
				$raw  = $row[ $key . '__sort' ] ?? null;
				echo '<td' . ( ! empty( $col['num'] ) ? ' class="num"' : '' ) . ( null !== $raw ? ' data-value="' . esc_attr( (string) $raw ) . '"' : '' ) . '>';
				echo ! empty( $col['html'] ) ? wp_kses_post( (string) $cell ) : esc_html( (string) $cell );
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Escaped link HTML for table cells marked 'html'.
	 *
	 * @param string $url   URL.
	 * @param string $label Label.
	 * @return string
	 */
	public static function link( string $url, string $label ): string {
		return $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label );
	}

	/**
	 * Badge HTML.
	 *
	 * @param string $label Label.
	 * @param string $tone  good|bad|warn|info|muted.
	 * @return string
	 */
	public static function badge( string $label, string $tone = 'muted' ): string {
		return '<span class="nsolml-badge nsolml-badge--' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Interactive chart: first series as bars (an area for long ranges), second
	 * as a line. Works without JavaScript; with it, hovering shows a tooltip.
	 *
	 * @param array<string, array> $series     date => row.
	 * @param string               $bar_key    Row key for the first series.
	 * @param string               $line_key   Row key for the second series.
	 * @param string               $bar_label  Legend.
	 * @param string               $line_label Legend.
	 * @return void
	 */
	public static function chart( array $series, string $bar_key, string $line_key, string $bar_label, string $line_label ): void {
		$n = count( $series );
		if ( 0 === $n ) {
			return;
		}
		$bars  = array_map( fn( $r ) => (float) $r[ $bar_key ], array_values( $series ) );
		$line  = array_map( fn( $r ) => (float) $r[ $line_key ], array_values( $series ) );
		$dates = array_keys( $series );

		if ( 0.0 === (float) max( array_map( 'abs', array_merge( $bars, $line ) ) ) ) {
			self::empty_state( __( 'No sales in this period yet. The chart fills in as orders come in.', 'nsol-margin-ledger-for-woocommerce' ) );
			return;
		}

		$w     = 900;
		$h     = 280;
		$pl    = 64;
		$pr    = 16;
		$pt    = 16;
		$pb    = 30;
		$top   = max( 0.0, ...$bars, ...$line );
		$low   = min( 0.0, ...$bars, ...$line );
		[ $low, $top, $step ] = self::nice_scale( $low, $top );
		$ih    = $h - $pt - $pb;
		$iw    = $w - $pl - $pr;
		$y     = fn( float $v ) => $pt + ( $top - $v ) / ( $top - $low ) * $ih;
		$bw    = $iw / $n;
		$area  = $n > 62;

		$points = [];
		foreach ( $dates as $i => $d ) {
			$points[] = [ self::date( $d ), self::money( $bars[ $i ] ), self::money( $line[ $i ] ) ];
		}

		echo '<figure class="nsolml-chart" data-nsolml-chart data-left="' . esc_attr( (string) $pl ) . '" data-width="' . esc_attr( (string) $iw ) . '" data-total="' . esc_attr( (string) $w ) . '" data-points="' . esc_attr( wp_json_encode( $points ) ) . '" data-labels="' . esc_attr( wp_json_encode( [ $bar_label, $line_label ] ) ) . '">';
		echo '<svg viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" role="img" aria-label="' . esc_attr( sprintf( /* translators: 1: series, 2: series, 3: start date, 4: end date */ __( '%1$s and %2$s from %3$s to %4$s', 'nsol-margin-ledger-for-woocommerce' ), $bar_label, $line_label, self::date( $dates[0] ), self::date( $dates[ $n - 1 ] ) ) ) . '" preserveAspectRatio="none">';
		for ( $v = $low; $v <= $top + $step / 2; $v += $step ) {
			$yy = round( $y( $v ), 1 );
			echo '<line x1="' . (int) $pl . '" x2="' . (int) ( $w - $pr ) . '" y1="' . esc_attr( (string) $yy ) . '" y2="' . esc_attr( (string) $yy ) . '" class="' . ( abs( $v ) < $step / 1000 ? 'nsolml-zero' : 'nsolml-grid' ) . '"/>';
			echo '<text x="' . (int) ( $pl - 8 ) . '" y="' . esc_attr( (string) ( $yy + 4 ) ) . '" class="nsolml-axis" text-anchor="end">' . esc_html( self::short_number( $v ) ) . '</text>';
		}
		$zero = $y( 0.0 );
		if ( $area ) {
			$d = 'M' . round( $pl + $bw / 2, 1 ) . ',' . round( $zero, 1 );
			foreach ( $bars as $i => $v ) {
				$d .= ' L' . round( $pl + $i * $bw + $bw / 2, 1 ) . ',' . round( $y( $v ), 1 );
			}
			$d .= ' L' . round( $pl + ( $n - 1 ) * $bw + $bw / 2, 1 ) . ',' . round( $zero, 1 ) . ' Z';
			echo '<path d="' . esc_attr( $d ) . '" class="nsolml-area"/>';
		} else {
			foreach ( $bars as $i => $v ) {
				$x  = $pl + $i * $bw + $bw * 0.18;
				$yy = min( $zero, $y( $v ) );
				$hh = max( 1, abs( $y( $v ) - $zero ) );
				echo '<rect x="' . esc_attr( (string) round( $x, 1 ) ) . '" y="' . esc_attr( (string) round( $yy, 1 ) ) . '" width="' . esc_attr( (string) round( $bw * 0.64, 1 ) ) . '" height="' . esc_attr( (string) round( $hh, 1 ) ) . '" rx="2" class="nsolml-bar' . ( $v < 0 ? ' is-neg' : '' ) . '"/>';
			}
		}
		$pts = [];
		foreach ( $line as $i => $v ) {
			$pts[] = round( $pl + $i * $bw + $bw / 2, 1 ) . ',' . round( $y( $v ), 1 );
		}
		echo '<polyline points="' . esc_attr( implode( ' ', $pts ) ) . '" class="nsolml-line"/>';
		echo '<line class="nsolml-cursor" x1="0" x2="0" y1="' . (int) $pt . '" y2="' . (int) ( $h - $pb ) . '" visibility="hidden"/>';
		$ticks = min( 6, $n );
		$seen  = [];
		for ( $t = 0; $t < $ticks; $t++ ) {
			$i = $ticks > 1 ? (int) round( $t * ( $n - 1 ) / ( $ticks - 1 ) ) : 0;
			if ( isset( $seen[ $i ] ) ) {
				continue;
			}
			$seen[ $i ] = true;
			$anchor     = 0 === $t ? 'start' : ( $ticks - 1 === $t ? 'end' : 'middle' );
			$x          = 0 === $t ? $pl : ( $ticks - 1 === $t ? $w - $pr : $pl + $i * $bw + $bw / 2 );
			echo '<text x="' . esc_attr( (string) round( $x, 1 ) ) . '" y="' . (int) ( $h - 8 ) . '" class="nsolml-axis" text-anchor="' . esc_attr( $anchor ) . '">' . esc_html( date_i18n( 'M j', (int) strtotime( $dates[ $i ] . ' 12:00:00' ) ) ) . '</text>';
		}
		echo '</svg><div class="nsolml-tip" hidden></div>';
		echo '<figcaption><span class="nsolml-key nsolml-key--bar"></span>' . esc_html( $bar_label ) . '<span class="nsolml-key nsolml-key--line"></span>' . esc_html( $line_label ) . '</figcaption></figure>';
	}

	/**
	 * Round axis bounds to readable steps.
	 *
	 * @param float $min Min.
	 * @param float $max Max.
	 * @return array{0: float, 1: float, 2: float} [min, max, step]
	 */
	private static function nice_scale( float $min, float $max ): array {
		$range = $max - $min;
		if ( $range <= 0 ) {
			return [ 0.0, 1.0, 0.25 ];
		}
		$raw  = $range / 4;
		$mag  = 10 ** floor( log10( $raw ) );
		$norm = $raw / $mag;
		$step = ( $norm <= 1 ? 1 : ( $norm <= 2 ? 2 : ( $norm <= 2.5 ? 2.5 : ( $norm <= 5 ? 5 : 10 ) ) ) ) * $mag;
		return [ floor( $min / $step ) * $step, ceil( $max / $step ) * $step, $step ];
	}

	/**
	 * Horizontal bar list (for breakdowns).
	 *
	 * @param array<int, array{label: string, value: float, display: string}> $items Items.
	 * @return void
	 */
	public static function bar_list( array $items ): void {
		if ( empty( $items ) ) {
			self::empty_state( __( 'No data for this period.', 'nsol-margin-ledger-for-woocommerce' ) );
			return;
		}
		$max = max( array_map( fn( $i ) => abs( $i['value'] ), $items ) );
		$max = $max > 0 ? $max : 1;
		echo '<ul class="nsolml-bars">';
		foreach ( $items as $i ) {
			$pct = max( 1, abs( $i['value'] ) / $max * 100 );
			echo '<li><span class="nsolml-bars-label" title="' . esc_attr( $i['label'] ) . '">' . esc_html( $i['label'] ) . '</span><span class="nsolml-bars-value">' . esc_html( $i['display'] ) . '</span><span class="nsolml-bars-track"><span class="nsolml-bars-fill' . ( $i['value'] < 0 ? ' is-neg' : '' ) . '" style="width:' . esc_attr( (string) round( $pct, 1 ) ) . '%"></span></span></li>';
		}
		echo '</ul>';
	}

	/**
	 * Compact number for axis labels.
	 *
	 * @param float $v Value.
	 * @return string
	 */
	public static function short_number( float $v ): string {
		$a = abs( $v );
		if ( $a >= 1000000 ) {
			return number_format_i18n( $v / 1000000, $a >= 10000000 ? 0 : 1 ) . 'M';
		}
		if ( $a >= 1000 ) {
			return number_format_i18n( $v / 1000, $a >= 10000 ? 0 : 1 ) . 'k';
		}
		return number_format_i18n( $v, $a < 10 && $a > 0 && floor( $a ) !== $a ? 1 : 0 );
	}

	/**
	 * Admin-post form opening tag with nonce and action.
	 *
	 * @param string $action Action key (without nsolml_ prefix).
	 * @param string $class  CSS class.
	 * @return void
	 */
	public static function form_open( string $action, string $class = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( trim( 'nsolml-form-busy ' . $class ) ) . '">';
		echo '<input type="hidden" name="action" value="nsolml_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'nsolml_' . $action );
	}

	/**
	 * URL to a plugin admin page.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Args.
	 * @return string
	 */
	public static function url( string $page, array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => $page ], $args ), admin_url( 'admin.php' ) );
	}
}
