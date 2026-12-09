/**
 * Lintora panel in the Elementor editor.
 *
 * Audits the live preview, updates as you edit and selects the widget that
 * needs fixing when you click an issue.
 *
 * @package Lintora
 */
( function ( window, document ) {
	'use strict';

	var cfg = window.lintoraEditor;
	var Checks = window.LintoraChecks;
	if ( ! cfg || ! Checks ) {
		return;
	}
	var __ = window.wp.i18n.__;
	var _n = window.wp.i18n._n;
	var sprintf = window.wp.i18n.sprintf;

	var state = {
		issues: [],
		page: null,
		pageBusy: false,
		category: '',
		open: false,
		observer: null,
		observedDoc: null,
		timer: null,
		lastRun: 0
	};
	var ui = {};

	/* ---------- helpers ---------- */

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

	function previewFrame() {
		return document.getElementById( 'elementor-preview-iframe' );
	}

	function previewDoc() {
		var f = previewFrame();
		try {
			return f && f.contentDocument && f.contentDocument.body ? f.contentDocument : null;
		} catch ( e ) {
			return null;
		}
	}

	function currentDocument() {
		var info = { id: cfg.post.id, part: cfg.post.part, template: cfg.post.template };
		try {
			var d = window.elementor && window.elementor.documents && window.elementor.documents.getCurrent();
			if ( d && d.id ) {
				info.id = d.id;
				if ( d.id !== cfg.post.id && d.config && d.config.type ) {
					info.part = d.config.type.indexOf( 'wp-' ) !== 0 && d.config.type !== 'landing-page';
				}
			}
			var page = window.elementor && window.elementor.settings && window.elementor.settings.page;
			if ( info.id === cfg.post.id && page && page.model && typeof page.model.get === 'function' ) {
				var tpl = page.model.get( 'template' );
				if ( typeof tpl === 'string' ) {
					info.template = tpl === 'default' ? '' : tpl;
				}
			}
		} catch ( e ) {}
		return info;
	}

	function widgetLabel( widget ) {
		if ( ! widget ) {
			return '';
		}
		try {
			var cache = window.elementor && window.elementor.widgetsCache;
			if ( cache && cache[ widget ] && cache[ widget ].title ) {
				return cache[ widget ].title;
			}
		} catch ( e ) {}
		var name = widget.replace( /[-_.]/g, ' ' );
		return name.charAt( 0 ).toUpperCase() + name.slice( 1 );
	}

	function severityLabel( sev ) {
		return { error: __( 'Error', 'lintora' ), warning: __( 'Warning', 'lintora' ), notice: __( 'Notice', 'lintora' ) }[ sev ] || sev;
	}

	/* ---------- running ---------- */

	function run() {
		var doc = previewDoc();
		if ( ! doc ) {
			return;
		}
		var info = currentDocument();
		var root = doc.querySelector( '[data-elementor-id="' + info.id + '"]' );
		if ( ! root ) {
			state.issues = [];
			state.noRoot = true;
			render();
			return;
		}
		state.noRoot = false;
		state.issues = Checks.run( root, { part: info.part, template: info.template } );
		state.issues.sort( function ( a, b ) {
			return Checks.severityOrder[ Checks.defs[ a.code ].severity ] - Checks.severityOrder[ Checks.defs[ b.code ].severity ];
		} );
		state.lastRun = Date.now();
		render();
	}

	function schedule() {
		clearTimeout( state.timer );
		state.timer = setTimeout( run, 1200 );
	}

	function observe() {
		var doc = previewDoc();
		if ( ! doc || doc === state.observedDoc ) {
			return;
		}
		if ( state.observer ) {
			state.observer.disconnect();
		}
		state.observedDoc = doc;
		injectPreviewStyle( doc );
		state.observer = new window.MutationObserver( function ( list ) {
			for ( var i = 0; i < list.length; i++ ) {
				var t = list[ i ].target;
				if ( t && t.nodeType === 1 && t.classList && t.classList.contains( 'lintora-flash' ) && list[ i ].type === 'attributes' ) {
					continue;
				}
				schedule();
				return;
			}
		} );
		state.observer.observe( doc.body, {
			childList: true,
			subtree: true,
			characterData: true,
			attributes: true,
			attributeFilter: [ 'alt', 'href', 'aria-label', 'aria-labelledby', 'aria-hidden', 'title', 'target', 'tabindex', 'data-settings', 'src' ]
		} );
		run();
	}

	function injectPreviewStyle( doc ) {
		if ( doc.getElementById( 'lintora-preview-style' ) ) {
			return;
		}
		var s = doc.createElement( 'style' );
		s.id = 'lintora-preview-style';
		s.textContent = '.lintora-flash{outline:3px solid #d63638 !important;outline-offset:3px !important;box-shadow:0 0 0 6px rgba(214,54,56,.25) !important;transition:outline-color .3s}';
		doc.head.appendChild( s );
	}

	/* ---------- selecting elements ---------- */

	function selectElement( id ) {
		if ( ! id ) {
			return false;
		}
		try {
			var container = window.elementor && typeof window.elementor.getContainer === 'function' ? window.elementor.getContainer( id ) : null;
			if ( container && window.$e && typeof window.$e.run === 'function' ) {
				try {
					window.$e.run( 'document/elements/select', { container: container } );
					return true;
				} catch ( e1 ) {
					try {
						window.$e.run( 'panel/editor/open', { model: container.model, view: container.view } );
						return true;
					} catch ( e2 ) {}
				}
			}
		} catch ( e ) {}
		return false;
	}

	function flash( node ) {
		if ( ! node || ! node.classList ) {
			return;
		}
		try {
			node.scrollIntoView( { block: 'center', behavior: 'smooth' } );
		} catch ( e ) {
			node.scrollIntoView();
		}
		node.classList.add( 'lintora-flash' );
		setTimeout( function () {
			node.classList.remove( 'lintora-flash' );
		}, 2600 );
	}

	function goTo( issue ) {
		var doc = previewDoc();
		var node = issue.node && issue.node.isConnected ? issue.node : null;
		if ( ! node && doc && issue.element ) {
			node = doc.querySelector( '[data-id="' + issue.element + '"]' );
		}
		var selected = selectElement( issue.element );
		flash( node );
		announce( selected ? sprintf( /* translators: %s: widget name. */ __( 'Selected: %s', 'lintora' ), widgetLabel( issue.widget ) || issue.element ) : __( 'Element highlighted in the preview.', 'lintora' ) );
	}

	/* ---------- published page ---------- */

	function checkPublished() {
		if ( state.pageBusy ) {
			return;
		}
		state.pageBusy = true;
		render();
		var body = new window.FormData();
		body.append( 'action', 'lintora_fetch_page' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'post_id', cfg.post.id );
		window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					state.page = { error: json && json.data && json.data.message ? json.data.message : __( 'The page could not be loaded.', 'lintora' ), issues: [] };
					return;
				}
				var parsed = new window.DOMParser().parseFromString( json.data.html, 'text/html' );
				state.page = { error: '', issues: Checks.runPage( parsed, json.data.url ), url: json.data.url };
			} )
			.catch( function () {
				state.page = { error: __( 'The page could not be loaded.', 'lintora' ), issues: [] };
			} )
			.then( function () {
				state.pageBusy = false;
				render();
			} );
	}

	/* ---------- UI ---------- */

	function announce( msg ) {
		if ( ui.live ) {
			ui.live.textContent = '';
			setTimeout( function () {
				ui.live.textContent = msg;
			}, 50 );
		}
	}

	function build() {
		ui.badge = el( 'span', { class: 'lintora-fab-badge', 'aria-hidden': 'true' } );
		ui.fab = el( 'button', {
			type: 'button',
			class: 'lintora-fab',
			'aria-expanded': 'false',
			'aria-controls': 'lintora-drawer',
			onclick: function () {
				toggle();
			}
		}, [ el( 'span', { class: 'lintora-fab-icon', 'aria-hidden': 'true' } ), el( 'span', { class: 'lintora-fab-text', text: __( 'Audit', 'lintora' ) } ), ui.badge ] );

		ui.summary = el( 'p', { class: 'lintora-summary' } );
		ui.list = el( 'div', { class: 'lintora-list' } );
		ui.pageBox = el( 'div', { class: 'lintora-page' } );
		ui.live = el( 'div', { class: 'lintora-sr', role: 'status', 'aria-live': 'polite' } );

		var tabs = el( 'div', { class: 'lintora-tabs', role: 'group', 'aria-label': __( 'Show', 'lintora' ) } );
		[ [ '', __( 'All', 'lintora' ) ], [ 'a11y', __( 'Accessibility', 'lintora' ) ], [ 'seo', __( 'SEO', 'lintora' ) ] ].forEach( function ( t ) {
			tabs.appendChild( el( 'button', {
				type: 'button',
				class: 'lintora-tab',
				'data-cat': t[ 0 ],
				'aria-pressed': t[ 0 ] === state.category ? 'true' : 'false',
				onclick: function () {
					state.category = t[ 0 ];
					Array.prototype.forEach.call( tabs.children, function ( b ) {
						b.setAttribute( 'aria-pressed', b.getAttribute( 'data-cat' ) === state.category ? 'true' : 'false' );
					} );
					render();
				}
			}, [ t[ 1 ] ] ) );
		} );

		ui.recheck = el( 'button', { type: 'button', class: 'lintora-btn', onclick: function () {
			run();
			announce( __( 'Audit updated.', 'lintora' ) );
		} }, [ __( 'Check again', 'lintora' ) ] );

		var actions = el( 'div', { class: 'lintora-actions' }, [ ui.recheck ] );
		if ( cfg.reportUrl ) {
			actions.appendChild( el( 'a', { class: 'lintora-link', href: cfg.reportUrl, target: '_blank', rel: 'noopener' }, [ __( 'Site report', 'lintora' ), el( 'span', { class: 'lintora-sr', text: ' ' + __( '(opens in a new tab)', 'lintora' ) } ) ] ) );
		}

		ui.drawer = el( 'aside', { id: 'lintora-drawer', class: 'lintora-drawer', 'aria-label': __( 'Lintora SEO & accessibility audit', 'lintora' ), hidden: true }, [
			el( 'div', { class: 'lintora-head' }, [
				el( 'h2', { class: 'lintora-h', text: __( 'SEO & accessibility audit', 'lintora' ) } ),
				el( 'button', { type: 'button', class: 'lintora-close', 'aria-label': __( 'Close audit panel', 'lintora' ), onclick: function () {
					toggle( false );
				} }, [ '×' ] )
			] ),
			actions,
			tabs,
			ui.summary,
			ui.list,
			ui.pageBox,
			el( 'p', { class: 'lintora-foot', text: __( 'Automated checks cannot find every problem. Colour contrast, keyboard use and meaning still need a manual check.', 'lintora' ) } ),
			ui.live
		] );

		document.body.appendChild( ui.fab );
		document.body.appendChild( ui.drawer );

		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && state.open && ui.drawer.contains( document.activeElement ) ) {
				toggle( false );
			}
		} );
	}

	function toggle( force ) {
		state.open = typeof force === 'boolean' ? force : ! state.open;
		ui.drawer.hidden = ! state.open;
		ui.fab.setAttribute( 'aria-expanded', state.open ? 'true' : 'false' );
		document.body.classList.toggle( 'lintora-open', state.open );
		if ( state.open ) {
			run();
			var first = ui.drawer.querySelector( '.lintora-close' );
			if ( first ) {
				first.focus();
			}
		} else {
			ui.fab.focus();
		}
	}

	function issueItem( issue ) {
		var def = Checks.defs[ issue.code ];
		var label = widgetLabel( issue.widget );
		var main = el( 'button', { type: 'button', class: 'lintora-issue-main', disabled: ! issue.element && ! issue.node, onclick: function () {
			goTo( issue );
		} }, [
			el( 'span', { class: 'lintora-sev lintora-sev-' + def.severity, text: severityLabel( def.severity ) } ),
			el( 'span', { class: 'lintora-issue-title', text: def.title } ),
			label ? el( 'span', { class: 'lintora-issue-widget', text: label } ) : null,
			issue.detail ? el( 'span', { class: 'lintora-issue-detail', text: issue.detail } ) : null
		] );
		var details = el( 'details', { class: 'lintora-help' }, [
			el( 'summary', { text: __( 'How to fix', 'lintora' ) } ),
			el( 'p', { text: def.help } ),
			def.wcag ? el( 'p', { class: 'lintora-wcag', text: sprintf( /* translators: %s: WCAG success criteria numbers. */ __( 'WCAG %s', 'lintora' ), def.wcag ) } ) : null,
			issue.snippet ? el( 'code', { class: 'lintora-snippet', text: issue.snippet } ) : null
		] );
		return el( 'li', { class: 'lintora-issue' }, [ main, details ] );
	}

	function render() {
		if ( ! ui.fab ) {
			return;
		}
		var counts = Checks.counts( state.issues );
		var total = counts.error + counts.warning + counts.notice;
		ui.badge.textContent = counts.error ? String( counts.error ) : ( total ? String( total ) : '✓' );
		ui.badge.className = 'lintora-fab-badge ' + ( counts.error ? 'is-error' : ( total ? 'is-warning' : 'is-ok' ) );
		ui.fab.setAttribute( 'aria-label', sprintf( /* translators: 1: errors, 2: warnings, 3: notices. */ __( 'SEO & accessibility audit: %1$d errors, %2$d warnings, %3$d notices', 'lintora' ), counts.error, counts.warning, counts.notice ) );

		if ( ! state.open ) {
			return;
		}

		if ( state.noRoot ) {
			ui.summary.textContent = __( 'Waiting for the preview…', 'lintora' );
		} else if ( ! total ) {
			ui.summary.textContent = __( 'No issues found by the automated checks.', 'lintora' );
		} else {
			ui.summary.textContent = [
				sprintf( /* translators: %d: number of errors. */ _n( '%d error', '%d errors', counts.error, 'lintora' ), counts.error ),
				sprintf( /* translators: %d: number of warnings. */ _n( '%d warning', '%d warnings', counts.warning, 'lintora' ), counts.warning ),
				sprintf( /* translators: %d: number of notices. */ _n( '%d notice', '%d notices', counts.notice, 'lintora' ), counts.notice )
			].join( ' · ' );
		}

		ui.list.textContent = '';
		var shown = state.issues.filter( function ( i ) {
			return Checks.inCategory( i.code, state.category );
		} );
		if ( shown.length ) {
			var ul = el( 'ul', { class: 'lintora-issues' } );
			shown.forEach( function ( i ) {
				ul.appendChild( issueItem( i ) );
			} );
			ui.list.appendChild( ul );
		} else if ( total ) {
			ui.list.appendChild( el( 'p', { class: 'lintora-empty', text: __( 'Nothing in this category.', 'lintora' ) } ) );
		}

		renderPage();
	}

	function renderPage() {
		ui.pageBox.textContent = '';
		if ( ! cfg.pageCheck || currentDocument().part ) {
			return;
		}
		ui.pageBox.appendChild( el( 'h3', { class: 'lintora-h3', text: __( 'Published page', 'lintora' ) } ) );
		if ( ! cfg.post.published ) {
			ui.pageBox.appendChild( el( 'p', { class: 'lintora-muted', text: __( 'Publish the page to check its title, meta description, language and H1 as visitors see them.', 'lintora' ) } ) );
			return;
		}
		ui.pageBox.appendChild( el( 'p', { class: 'lintora-muted', text: __( 'Checks the last published version with your theme, header and SEO plugin: title, meta description, language, number of H1, noindex and zoom.', 'lintora' ) } ) );
		ui.pageBox.appendChild( el( 'button', { type: 'button', class: 'lintora-btn', disabled: state.pageBusy, onclick: checkPublished }, [ state.pageBusy ? __( 'Checking…', 'lintora' ) : __( 'Check published page', 'lintora' ) ] ) );
		if ( ! state.page ) {
			return;
		}
		if ( state.page.error ) {
			ui.pageBox.appendChild( el( 'p', { class: 'lintora-error', text: state.page.error } ) );
			return;
		}
		var shown = state.page.issues.filter( function ( i ) {
			return Checks.inCategory( i.code, state.category );
		} );
		if ( ! shown.length ) {
			ui.pageBox.appendChild( el( 'p', { class: 'lintora-ok', text: __( 'No issues found on the published page.', 'lintora' ) } ) );
			return;
		}
		var ul = el( 'ul', { class: 'lintora-issues' } );
		shown.forEach( function ( i ) {
			ul.appendChild( issueItem( i ) );
		} );
		ui.pageBox.appendChild( ul );
	}

	/* ---------- start ---------- */

	function focusFromUrl() {
		var params = new window.URLSearchParams( window.location.search );
		var focus = ( params.get( 'lintora_focus' ) || '' ).replace( /[^a-zA-Z0-9_-]/g, '' );
		if ( params.get( 'lintora_open' ) ) {
			toggle( true );
		}
		if ( focus ) {
			var tries = 0;
			var t = setInterval( function () {
				var doc = previewDoc();
				var node = doc && doc.querySelector( '[data-id="' + focus + '"]' );
				if ( node || ++tries > 40 ) {
					clearInterval( t );
					if ( node ) {
						goTo( { element: focus, node: node, widget: node.getAttribute( 'data-widget_type' ) ? node.getAttribute( 'data-widget_type' ).replace( /\.default$/, '' ) : '' } );
					}
				}
			}, 500 );
		}
	}

	function start() {
		build();
		render();
		var focused = false;
		// The preview can reload (page settings, switching documents), so keep watching.
		setInterval( function () {
			var doc = previewDoc();
			if ( doc && doc.querySelector( '[data-elementor-id]' ) ) {
				observe();
				if ( ! focused ) {
					focused = true;
					focusFromUrl();
				}
			}
		}, 1000 );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}( window, document ) );
