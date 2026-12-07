/**
 * NSOL Margin Ledger for WooCommerce — admin interactions.
 *
 * Progressive enhancement only: every page works without this script.
 * No external requests are made.
 */
( function () {
	'use strict';

	const i18n = window.nsolmlAdmin || {};

	/** Date range: show custom dates, submit presets immediately. */
	function initRange() {
		document.querySelectorAll( '[data-nsolml-range]' ).forEach( ( form ) => {
			const select = form.querySelector( '[data-nsolml-range-select]' );
			const custom = form.querySelector( '[data-nsolml-custom]' );
			if ( ! select ) {
				return;
			}
			select.addEventListener( 'change', () => {
				if ( 'custom' === select.value ) {
					custom.hidden = false;
					const first = custom.querySelector( 'input' );
					if ( first ) {
						first.focus();
					}
				} else {
					form.submit();
				}
			} );
		} );
	}

	/** Selects that submit their form on change. */
	function initAutosubmit() {
		document.querySelectorAll( '[data-nsolml-autosubmit]' ).forEach( ( el ) => {
			el.addEventListener( 'change', () => el.form && el.form.submit() );
		} );
	}

	/** Confirm destructive actions. */
	function initConfirm() {
		document.querySelectorAll( '[data-nsolml-confirm]' ).forEach( ( el ) => {
			el.addEventListener( 'click', ( e ) => {
				// eslint-disable-next-line no-alert
				if ( ! window.confirm( el.getAttribute( 'data-nsolml-confirm' ) ) ) {
					e.preventDefault();
				}
			} );
		} );
	}

	/** Disable submit buttons while a form posts, to prevent double submits. */
	function initBusyForms() {
		document.querySelectorAll( 'form.nsolml-form-busy' ).forEach( ( form ) => {
			form.addEventListener( 'submit', () => {
				// Downloads do not navigate away; re-enable shortly after.
				const isDownload = !! form.querySelector( 'input[name="action"][value="nsolml_export_csv"]' );
				form.querySelectorAll( 'button, input[type="submit"]' ).forEach( ( btn ) => {
					window.setTimeout( () => {
						btn.disabled = true;
						btn.classList.add( 'is-busy' );
					}, 0 );
					if ( isDownload ) {
						window.setTimeout( () => {
							btn.disabled = false;
							btn.classList.remove( 'is-busy' );
						}, 2500 );
					}
				} );
			} );
		} );
	}

	/** Mark cost inputs that changed, and warn before leaving with unsaved costs. */
	function initCostEditor() {
		const inputs = document.querySelectorAll( '.nsolml-cost-input' );
		if ( ! inputs.length ) {
			return;
		}
		let dirty = false;
		inputs.forEach( ( input ) => {
			const original = input.value;
			input.addEventListener( 'input', () => {
				const changed = input.value !== original;
				input.classList.toggle( 'is-changed', changed );
				dirty = dirty || changed;
			} );
		} );
		const form = inputs[ 0 ].form;
		if ( form ) {
			form.addEventListener( 'submit', () => {
				dirty = false;
			} );
		}
		window.addEventListener( 'beforeunload', ( e ) => {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	}

	/** Client-side column sorting for tables marked data-nsolml-sortable. */
	function initSortable() {
		document.querySelectorAll( 'table[data-nsolml-sortable]' ).forEach( ( table ) => {
			const headers = table.querySelectorAll( 'th[data-sort]' );
			headers.forEach( ( th ) => {
				const btn = th.querySelector( '.nsolml-sort' );
				if ( ! btn ) {
					return;
				}
				btn.addEventListener( 'click', () => {
					const index = Array.prototype.indexOf.call( th.parentNode.children, th );
					const numeric = 'num' === th.getAttribute( 'data-sort' );
					const dir = 'descending' === th.getAttribute( 'aria-sort' ) ? 'ascending' : 'descending';
					headers.forEach( ( h ) => h.setAttribute( 'aria-sort', 'none' ) );
					th.setAttribute( 'aria-sort', dir );

					const tbody = table.tBodies[ 0 ];
					const rows = Array.from( tbody.rows );
					const value = ( row ) => {
						const cell = row.cells[ index ];
						if ( ! cell ) {
							return '';
						}
						if ( cell.hasAttribute( 'data-value' ) ) {
							const raw = cell.getAttribute( 'data-value' );
							return /^-?\d+(\.\d+)?$/.test( raw ) ? parseFloat( raw ) : raw.toLowerCase();
						}
						const text = cell.textContent.trim();
						if ( numeric ) {
							const n = parseFloat( text.replace( /[^0-9.\-−]/g, '' ).replace( '−', '-' ) );
							return isNaN( n ) ? -Infinity : n;
						}
						return text.toLowerCase();
					};
					rows.sort( ( a, b ) => {
						const x = value( a );
						const y = value( b );
						let r;
						if ( 'number' === typeof x && 'number' === typeof y ) {
							r = x - y;
						} else {
							r = String( x ).localeCompare( String( y ) );
						}
						return 'ascending' === dir ? r : -r;
					} );
					rows.forEach( ( row ) => tbody.appendChild( row ) );
				} );
			} );
		} );
	}

	/** Chart tooltip and cursor line. */
	function initCharts() {
		document.querySelectorAll( '[data-nsolml-chart]' ).forEach( ( fig ) => {
			const svg = fig.querySelector( 'svg' );
			const tip = fig.querySelector( '.nsolml-tip' );
			const cursor = fig.querySelector( '.nsolml-cursor' );
			let points;
			let labels;
			try {
				points = JSON.parse( fig.getAttribute( 'data-points' ) || '[]' );
				labels = JSON.parse( fig.getAttribute( 'data-labels' ) || '[]' );
			} catch ( err ) {
				return;
			}
			const left = parseFloat( fig.getAttribute( 'data-left' ) );
			const width = parseFloat( fig.getAttribute( 'data-width' ) );
			const total = parseFloat( fig.getAttribute( 'data-total' ) );
			const n = points.length;
			if ( ! svg || ! tip || ! n ) {
				return;
			}

			const show = ( clientX ) => {
				const rect = svg.getBoundingClientRect();
				const x = ( ( clientX - rect.left ) / rect.width ) * total;
				const i = Math.min( n - 1, Math.max( 0, Math.floor( ( ( x - left ) / width ) * n ) ) );
				const cx = left + ( i + 0.5 ) * ( width / n );
				cursor.setAttribute( 'x1', cx );
				cursor.setAttribute( 'x2', cx );
				cursor.setAttribute( 'visibility', 'visible' );

				tip.textContent = '';
				const head = document.createElement( 'strong' );
				head.textContent = points[ i ][ 0 ];
				tip.appendChild( head );
				[ 1, 2 ].forEach( ( k ) => {
					const row = document.createElement( 'span' );
					row.className = 'nsolml-tip-row nsolml-tip-row--' + k;
					row.textContent = labels[ k - 1 ] + ': ' + points[ i ][ k ];
					tip.appendChild( row );
				} );
				tip.hidden = false;
				const px = ( cx / total ) * rect.width;
				const flip = px > rect.width / 2;
				tip.style.left = flip ? '' : px + 12 + 'px';
				tip.style.right = flip ? rect.width - px + 12 + 'px' : '';
			};
			const hide = () => {
				tip.hidden = true;
				cursor.setAttribute( 'visibility', 'hidden' );
			};

			svg.addEventListener( 'mousemove', ( e ) => show( e.clientX ) );
			svg.addEventListener( 'mouseleave', hide );
			svg.addEventListener( 'touchstart', ( e ) => show( e.touches[ 0 ].clientX ), { passive: true } );
			svg.addEventListener( 'touchend', hide );
		} );
	}

	function init() {
		initRange();
		initAutosubmit();
		initConfirm();
		initBusyForms();
		initCostEditor();
		initSortable();
		initCharts();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
	// Exposed for debugging only.
	window.nsolmlAdmin = Object.assign( i18n, { init } );
}() );
