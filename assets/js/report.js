/**
 * Lintora site report.
 *
 * Renders each Elementor page on the server, runs the same checks as the
 * editor panel in the browser and saves the result.
 *
 * @package Lintora
 */
( function ( window, document ) {
	'use strict';

	var cfg = window.lintoraReport;
	var Checks = window.LintoraChecks;
	if ( ! cfg || ! Checks ) {
		return;
	}
	var __ = window.wp.i18n.__;
	var _n = window.wp.i18n._n;
	var sprintf = window.wp.i18n.sprintf;

	var rows = [];
	var running = false;
	var stopRequested = false;
	var expanded = {};
	var $ = function ( id ) {
		return document.getElementById( id );
	};

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( k === 'text' ) {
				node.textContent = attrs[ k ];
			} else if ( k === 'class' ) {
				node.className = attrs[ k ];
			} else if ( k.indexOf( 'on' ) === 0 ) {
				node.addEventListener( k.slice( 2 ), attrs[ k ] );
			} else if ( attrs[ k ] !== null && attrs[ k ] !== false ) {
				node.setAttribute( k, attrs[ k ] === true ? '' : attrs[ k ] );
			}
		} );
		( children || [] ).forEach( function ( c ) {
			if ( c ) {
				node.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return node;
	}

	function post( action, data ) {
		var body = new window.FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json().catch( function () {
					throw new Error( sprintf( /* translators: %d: HTTP status code. */ __( 'Unexpected server response (HTTP %d).', 'lintora' ), r.status ) );
				} );
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( json && json.data && json.data.message ? json.data.message : __( 'Request failed.', 'lintora' ) );
				}
				return json.data;
			} );
	}

	function severityLabel( sev ) {
		return { error: __( 'Error', 'lintora' ), warning: __( 'Warning', 'lintora' ), notice: __( 'Notice', 'lintora' ) }[ sev ] || sev;
	}

	function allIssues( row ) {
		if ( ! row.result ) {
			return [];
		}
		var list = row.result.issues.map( function ( i ) {
			return Object.assign( { where: 'content' }, i );
		} );
		if ( row.result.page && row.result.page.issues ) {
			list = list.concat( row.result.page.issues.map( function ( i ) {
				return Object.assign( { where: 'page' }, i );
			} ) );
		}
		return list.filter( function ( i ) {
			return !! Checks.defs[ i.code ];
		} );
	}

	function focusUrl( row, element ) {
		var url = row.editUrl;
		var sep = url.indexOf( '?' ) === -1 ? '?' : '&';
		url += sep + 'lintora_open=1';
		if ( element ) {
			url += '&lintora_focus=' + encodeURIComponent( element );
		}
		return url;
	}

	function timeAgo( ts ) {
		if ( ! ts ) {
			return '';
		}
		var d = new Date( ts * 1000 );
		return d.toLocaleString();
	}

	/* ---------- audit ---------- */

	function auditRow( row ) {
		row.busy = true;
		row.error = '';
		renderTable();

		var result = { issues: [], page: null };

		return post( 'lintora_render', { post_id: row.id } )
			.then( function ( data ) {
				var doc = new window.DOMParser().parseFromString( '<!DOCTYPE html><html><body>' + data.html + '</body></html>', 'text/html' );
				var root = Checks.findRoot( doc, row.id );
				result.issues = Checks.serialize( Checks.run( root, { part: row.part, template: row.template } ) );

				if ( ! cfg.pageCheck || ! row.published || row.part ) {
					return null;
				}
				return post( 'lintora_fetch_page', { post_id: row.id } )
					.then( function ( page ) {
						var pdoc = new window.DOMParser().parseFromString( page.html, 'text/html' );
						result.page = { checked: true, error: '', url: page.url, issues: Checks.runPage( pdoc, page.url ) };
					} )
					.catch( function ( err ) {
						result.page = { checked: false, error: err.message, url: row.viewUrl, issues: [] };
					} );
			} )
			.then( function () {
				return post( 'lintora_save', { post_id: row.id, result: JSON.stringify( result ) } );
			} )
			.then( function ( data ) {
				row.result = data.result;
			} )
			.catch( function ( err ) {
				row.error = err.message;
			} )
			.then( function () {
				row.busy = false;
				renderAll();
			} );
	}

	function auditAll() {
		if ( running ) {
			return;
		}
		running = true;
		stopRequested = false;
		$( 'lintora-scan-all' ).disabled = true;
		$( 'lintora-scan-stop' ).hidden = false;
		var queue = rows.slice();
		var done = 0;
		var total = queue.length;

		function progress() {
			$( 'lintora-progress' ).textContent = sprintf( /* translators: 1: pages done, 2: total pages. */ __( 'Audited %1$d of %2$d pages…', 'lintora' ), done, total );
		}
		progress();

		function worker() {
			if ( stopRequested || ! queue.length ) {
				return Promise.resolve();
			}
			var row = queue.shift();
			return auditRow( row ).then( function () {
				done++;
				progress();
				return worker();
			} );
		}

		Promise.all( [ worker(), worker() ] ).then( function () {
			running = false;
			$( 'lintora-scan-all' ).disabled = false;
			$( 'lintora-scan-stop' ).hidden = true;
			$( 'lintora-progress' ).textContent = stopRequested ? sprintf( /* translators: %d: number of pages. */ __( 'Stopped after %d pages.', 'lintora' ), done ) : sprintf( /* translators: %d: number of pages. */ _n( 'Done: %d page audited.', 'Done: %d pages audited.', done, 'lintora' ), done );
		} );
	}

	/* ---------- rendering ---------- */

	function renderSummary() {
		var box = $( 'lintora-summary' );
		box.textContent = '';
		var audited = rows.filter( function ( r ) {
			return r.result;
		} );
		var c = { error: 0, warning: 0, notice: 0 };
		audited.forEach( function ( r ) {
			[ 'error', 'warning', 'notice' ].forEach( function ( k ) {
				c[ k ] += r.result.counts[ k ] || 0;
			} );
		} );
		var clean = audited.filter( function ( r ) {
			return ! r.result.counts.error && ! r.result.counts.warning && ! r.result.counts.notice;
		} ).length;
		var cards = [
			[ sprintf( /* translators: 1: audited pages, 2: all pages. */ __( '%1$d of %2$d', 'lintora' ), audited.length, rows.length ), __( 'Pages audited', 'lintora' ), '' ],
			[ String( c.error ), __( 'Errors', 'lintora' ), 'error' ],
			[ String( c.warning ), __( 'Warnings', 'lintora' ), 'warning' ],
			[ String( c.notice ), __( 'Notices', 'lintora' ), 'notice' ],
			[ String( clean ), __( 'Pages without issues', 'lintora' ), 'ok' ]
		];
		cards.forEach( function ( card ) {
			box.appendChild( el( 'div', { class: 'lintora-card' + ( card[ 2 ] ? ' is-' + card[ 2 ] : '' ) }, [
				el( 'span', { class: 'lintora-card-num', text: card[ 0 ] } ),
				el( 'span', { class: 'lintora-card-label', text: card[ 1 ] } )
			] ) );
		} );
	}

	function renderTop() {
		var box = $( 'lintora-top' );
		box.textContent = '';
		var byCode = {};
		rows.forEach( function ( r ) {
			var seen = {};
			allIssues( r ).forEach( function ( i ) {
				byCode[ i.code ] = byCode[ i.code ] || { count: 0, pages: 0 };
				byCode[ i.code ].count++;
				if ( ! seen[ i.code ] ) {
					seen[ i.code ] = true;
					byCode[ i.code ].pages++;
				}
			} );
		} );
		var codes = Object.keys( byCode ).sort( function ( a, b ) {
			var sa = Checks.severityOrder[ Checks.defs[ a ].severity ];
			var sb = Checks.severityOrder[ Checks.defs[ b ].severity ];
			return sa - sb || byCode[ b ].pages - byCode[ a ].pages;
		} );

		// Issue filter options.
		var select = $( 'lintora-filter-code' );
		var current = select.value;
		while ( select.options.length > 1 ) {
			select.remove( 1 );
		}
		codes.forEach( function ( code ) {
			select.appendChild( el( 'option', { value: code, text: Checks.defs[ code ].title + ' (' + byCode[ code ].count + ')' } ) );
		} );
		select.value = byCode[ current ] ? current : '';

		if ( ! codes.length ) {
			return;
		}
		box.appendChild( el( 'h2', { text: __( 'What to fix first', 'lintora' ) } ) );
		var ol = el( 'ol', { class: 'lintora-top-list' } );
		codes.slice( 0, 8 ).forEach( function ( code ) {
			var d = Checks.defs[ code ];
			ol.appendChild( el( 'li', {}, [
				el( 'span', { class: 'lintora-sev lintora-sev-' + d.severity, text: severityLabel( d.severity ) } ),
				' ',
				el( 'button', { type: 'button', class: 'button-link', onclick: function () {
					select.value = code;
					renderTable();
				} }, [ d.title ] ),
				' ',
				el( 'span', { class: 'lintora-muted', text: sprintf( /* translators: 1: number of occurrences, 2: number of pages. */ _n( '%1$d× on %2$d page', '%1$d× on %2$d pages', byCode[ code ].pages, 'lintora' ), byCode[ code ].count, byCode[ code ].pages ) } )
			] ) );
		} );
		box.appendChild( ol );
	}

	function detailsRow( row, issues ) {
		var td = el( 'td', { colspan: '7' } );
		if ( row.error ) {
			td.appendChild( el( 'p', { class: 'lintora-error', text: row.error } ) );
		}
		if ( row.result && row.result.page && row.result.page.error ) {
			td.appendChild( el( 'p', { class: 'lintora-muted', text: sprintf( /* translators: %s: error message. */ __( 'Published page not checked: %s', 'lintora' ), row.result.page.error ) } ) );
		}
		if ( ! issues.length ) {
			td.appendChild( el( 'p', { class: 'lintora-ok', text: row.result ? __( 'No issues found by the automated checks.', 'lintora' ) : __( 'Not audited yet.', 'lintora' ) } ) );
			return el( 'tr', { class: 'lintora-details' }, [ td ] );
		}
		var ul = el( 'ul', { class: 'lintora-issues' } );
		issues.sort( function ( a, b ) {
			return Checks.severityOrder[ Checks.defs[ a.code ].severity ] - Checks.severityOrder[ Checks.defs[ b.code ].severity ];
		} ).forEach( function ( i ) {
			var d = Checks.defs[ i.code ];
			var meta = [];
			if ( i.where === 'page' ) {
				meta.push( __( 'published page', 'lintora' ) );
			}
			if ( i.widget ) {
				meta.push( i.widget );
			}
			if ( d.wcag ) {
				meta.push( 'WCAG ' + d.wcag );
			}
			ul.appendChild( el( 'li', { class: 'lintora-issue' }, [
				el( 'div', { class: 'lintora-issue-row' }, [
					el( 'span', { class: 'lintora-sev lintora-sev-' + d.severity, text: severityLabel( d.severity ) } ),
					el( 'strong', { text: d.title } ),
					meta.length ? el( 'span', { class: 'lintora-muted', text: meta.join( ' · ' ) } ) : null,
					i.where !== 'page' ? el( 'a', { class: 'lintora-fix', href: focusUrl( row, i.element ) }, [ i.element ? __( 'Fix in Elementor', 'lintora' ) : __( 'Open in Elementor', 'lintora' ) ] ) : null
				] ),
				i.detail ? el( 'div', { class: 'lintora-issue-detail', text: i.detail } ) : null,
				el( 'details', { class: 'lintora-help' }, [
					el( 'summary', { text: __( 'How to fix', 'lintora' ) } ),
					el( 'p', { text: d.help } ),
					i.snippet ? el( 'code', { class: 'lintora-snippet', text: i.snippet } ) : null
				] )
			] ) );
		} );
		td.appendChild( ul );
		return el( 'tr', { class: 'lintora-details' }, [ td ] );
	}

	function renderTable() {
		var tbody = $( 'lintora-table' ).querySelector( 'tbody' );
		tbody.textContent = '';
		var text = ( $( 'lintora-filter-text' ).value || '' ).toLowerCase();
		var code = $( 'lintora-filter-code' ).value;
		var cat = $( 'lintora-filter-cat' ).value;

		var shown = rows.filter( function ( r ) {
			if ( text && r.title.toLowerCase().indexOf( text ) === -1 ) {
				return false;
			}
			if ( code || cat ) {
				return allIssues( r ).some( function ( i ) {
					return ( ! code || i.code === code ) && Checks.inCategory( i.code, cat );
				} );
			}
			return true;
		} );

		if ( ! rows.length ) {
			tbody.appendChild( el( 'tr', {}, [ el( 'td', { colspan: '7', text: __( 'No pages built with Elementor were found.', 'lintora' ) } ) ] ) );
			return;
		}
		if ( ! shown.length ) {
			tbody.appendChild( el( 'tr', {}, [ el( 'td', { colspan: '7', text: __( 'No pages match the filters.', 'lintora' ) } ) ] ) );
			return;
		}

		shown.forEach( function ( row ) {
			var issues = allIssues( row ).filter( function ( i ) {
				return ( ! code || i.code === code ) && Checks.inCategory( i.code, cat );
			} );
			var c = row.result ? Checks.counts( issues ) : null;
			var toggleId = 'lintora-row-' + row.id;
			var isOpen = !! expanded[ row.id ];

			var titleCell = el( 'td', { class: 'lintora-col-title' }, [
				el( 'strong', {}, [ el( 'a', { href: row.editUrl }, [ row.title ] ) ] ),
				row.status !== 'publish' ? el( 'span', { class: 'lintora-status', text: ' — ' + row.statusL } ) : null,
				row.viewUrl && row.published ? el( 'div', { class: 'lintora-url' }, [ el( 'a', { href: row.viewUrl, target: '_blank', rel: 'noopener' }, [ row.viewUrl.replace( /^https?:\/\//, '' ), el( 'span', { class: 'screen-reader-text', text: ' ' + __( '(opens in a new tab)', 'lintora' ) } ) ] ) ] ) : null
			] );

			var lastCell;
			if ( row.busy ) {
				lastCell = el( 'td', { text: __( 'Auditing…', 'lintora' ) } );
			} else if ( row.error ) {
				lastCell = el( 'td', { class: 'lintora-error', text: __( 'Failed', 'lintora' ) } );
			} else if ( row.result ) {
				var stale = row.modified && row.result.time < row.modified;
				lastCell = el( 'td', {}, [ timeAgo( row.result.time ), stale ? el( 'div', { class: 'lintora-stale', text: __( 'Page changed since', 'lintora' ) } ) : null ] );
			} else {
				lastCell = el( 'td', { class: 'lintora-muted', text: __( 'Not audited', 'lintora' ) } );
			}

			var tr = el( 'tr', { class: 'lintora-row' }, [
				titleCell,
				el( 'td', { text: row.part ? row.type + ' (' + row.docType + ')' : row.type } ),
				el( 'td', { class: c && c.error ? 'lintora-num is-error' : 'lintora-num', text: c ? String( c.error ) : '—' } ),
				el( 'td', { class: c && c.warning ? 'lintora-num is-warning' : 'lintora-num', text: c ? String( c.warning ) : '—' } ),
				el( 'td', { class: 'lintora-num', text: c ? String( c.notice ) : '—' } ),
				lastCell,
				el( 'td', { class: 'lintora-actions-cell' }, [
					el( 'button', { type: 'button', class: 'button button-small', disabled: row.busy || running, onclick: function () {
						expanded[ row.id ] = true;
						auditRow( row );
					} }, [ row.result ? __( 'Audit again', 'lintora' ) : __( 'Audit', 'lintora' ) ] ),
					' ',
					el( 'button', { type: 'button', class: 'button button-small', 'aria-expanded': isOpen ? 'true' : 'false', 'aria-controls': toggleId, onclick: function () {
						expanded[ row.id ] = ! expanded[ row.id ];
						renderTable();
					} }, [ isOpen ? __( 'Hide issues', 'lintora' ) : __( 'Show issues', 'lintora' ) ] )
				] )
			] );
			tbody.appendChild( tr );
			if ( isOpen ) {
				var d = detailsRow( row, issues );
				d.id = toggleId;
				tbody.appendChild( d );
			}
		} );
	}

	function renderAll() {
		renderSummary();
		renderTop();
		renderTable();
	}

	/* ---------- start ---------- */

	function start() {
		if ( ! $( 'lintora-scan-all' ) ) {
			return; // Settings or checks tab.
		}
		$( 'lintora-scan-all' ).addEventListener( 'click', auditAll );
		$( 'lintora-scan-stop' ).addEventListener( 'click', function () {
			stopRequested = true;
		} );
		$( 'lintora-csv' ).setAttribute( 'href', cfg.csvUrl );
		[ 'lintora-filter-text', 'lintora-filter-code', 'lintora-filter-cat' ].forEach( function ( id ) {
			$( id ).addEventListener( 'input', renderTable );
			$( id ).addEventListener( 'change', renderTable );
		} );

		post( 'lintora_list', {} )
			.then( function ( data ) {
				rows = data.rows || [];
				renderAll();
			} )
			.catch( function ( err ) {
				var tbody = $( 'lintora-table' ).querySelector( 'tbody' );
				tbody.textContent = '';
				tbody.appendChild( el( 'tr', {}, [ el( 'td', { colspan: '7', class: 'lintora-error', text: err.message } ) ] ) );
			} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}( window, document ) );
