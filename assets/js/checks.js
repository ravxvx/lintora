/**
 * Lintora check engine.
 *
 * Runs on a live DOM (the Elementor preview iframe) or on a document parsed
 * with DOMParser (site report). Nothing here relies on layout or computed
 * styles, so both give the same result for the same markup.
 *
 * @package Lintora
 */
( function ( window ) {
	'use strict';

	var data = window.lintoraData || { defs: {}, vague: [], newTab: [], thinWords: 300, homeUrl: '' };

	// Elementor editor UI inside the preview: never audit it.
	var EDITOR_UI = [
		'.elementor-editor-element-settings',
		'.elementor-element-overlay',
		'.elementor-add-section',
		'#elementor-add-new-section',
		'.elementor-add-section-inline',
		'.elementor-empty-view',
		'.elementor-widget-empty',
		'.elementor-first-add',
		'.elementor-sortable-placeholder',
		'[data-elementor-editor-ui]',
		'.lintora-ignore',
		'script',
		'style',
		'template',
		'noscript'
	].join( ',' );

	var FOCUSABLE = 'a[href], button, input:not([type="hidden"]), select, textarea, iframe, [tabindex], [contenteditable="true"], summary';

	function norm( s ) {
		return ( s || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function isEditorUi( el ) {
		return !! ( el.closest && el.closest( EDITOR_UI ) );
	}

	function isAriaHidden( el, root ) {
		var n = el;
		while ( n && n.nodeType === 1 ) {
			if ( n.getAttribute( 'aria-hidden' ) === 'true' || n.hasAttribute( 'hidden' ) ) {
				return true;
			}
			if ( n === root ) {
				break;
			}
			n = n.parentElement;
		}
		return false;
	}

	/**
	 * Text alternative of a subtree (simplified accessible name computation).
	 */
	function subtreeText( node ) {
		var out = '';
		var kids = node.childNodes;
		for ( var i = 0; i < kids.length; i++ ) {
			var k = kids[ i ];
			if ( k.nodeType === 3 ) {
				out += k.nodeValue;
			} else if ( k.nodeType === 1 ) {
				var tag = k.tagName.toLowerCase();
				if ( k.getAttribute( 'aria-hidden' ) === 'true' || k.hasAttribute( 'hidden' ) || tag === 'script' || tag === 'style' || tag === 'template' ) {
					continue;
				}
				if ( k.getAttribute( 'aria-label' ) && norm( k.getAttribute( 'aria-label' ) ) ) {
					out += ' ' + k.getAttribute( 'aria-label' ) + ' ';
				} else if ( tag === 'img' || ( tag === 'input' && ( k.getAttribute( 'type' ) || '' ).toLowerCase() === 'image' ) ) {
					out += ' ' + ( k.getAttribute( 'alt' ) || '' ) + ' ';
				} else if ( tag === 'svg' ) {
					var t = k.querySelector( 'title' );
					out += ' ' + ( t ? t.textContent : '' ) + ' ';
				} else {
					out += ' ' + subtreeText( k ) + ' ';
				}
			}
		}
		return out;
	}

	function byId( doc, id ) {
		try {
			return doc.getElementById( id );
		} catch ( e ) {
			return null;
		}
	}

	function accessibleName( el, doc ) {
		var lb = el.getAttribute( 'aria-labelledby' );
		if ( lb ) {
			var txt = lb.split( /\s+/ ).map( function ( id ) {
				var r = byId( doc, id );
				return r ? subtreeText( r ) : '';
			} ).join( ' ' );
			if ( norm( txt ) ) {
				return norm( txt );
			}
		}
		var al = norm( el.getAttribute( 'aria-label' ) );
		if ( al ) {
			return al;
		}
		var tag = el.tagName.toLowerCase();
		if ( tag === 'img' ) {
			return norm( el.getAttribute( 'alt' ) );
		}
		if ( tag === 'input' ) {
			var type = ( el.getAttribute( 'type' ) || 'text' ).toLowerCase();
			if ( type === 'submit' || type === 'button' || type === 'reset' ) {
				return norm( el.getAttribute( 'value' ) ) || ( type === 'submit' || type === 'reset' ? type : '' );
			}
			if ( type === 'image' ) {
				return norm( el.getAttribute( 'alt' ) || el.getAttribute( 'value' ) );
			}
		}
		if ( tag === 'input' || tag === 'select' || tag === 'textarea' ) {
			var id = el.getAttribute( 'id' );
			if ( id ) {
				var labels = doc.querySelectorAll( 'label[for]' );
				for ( var i = 0; i < labels.length; i++ ) {
					if ( labels[ i ].getAttribute( 'for' ) === id && norm( subtreeText( labels[ i ] ) ) ) {
						return norm( subtreeText( labels[ i ] ) );
					}
				}
			}
			var wrap = el.closest( 'label' );
			if ( wrap && norm( subtreeText( wrap ) ) ) {
				return norm( subtreeText( wrap ) );
			}
			return norm( el.getAttribute( 'title' ) );
		}
		var text = norm( subtreeText( el ) );
		if ( text ) {
			return text;
		}
		return norm( el.getAttribute( 'title' ) );
	}

	/**
	 * Elementor element (widget, container…) that holds a node.
	 */
	function elementorInfo( el, root ) {
		var holder = el.closest ? el.closest( '[data-id]' ) : null;
		if ( holder && root && ! root.contains( holder ) ) {
			holder = null;
		}
		// Elementor 4 atomic elements (e-heading, e-image…) carry only
		// data-interaction-id on the published page, not data-id.
		var atomic = el.closest ? el.closest( '[data-interaction-id]' ) : null;
		if ( atomic && root && ! root.contains( atomic ) ) {
			atomic = null;
		}
		if ( atomic && ( ! holder || holder.contains( atomic ) ) && atomic.getAttribute( 'data-interaction-id' ) !== ( holder && holder.getAttribute( 'data-id' ) ) ) {
			var base = ( ( atomic.className && typeof atomic.className === 'string' ? atomic.className : '' ).match( /\b(e-[a-z0-9-]+)-base\b/ ) || [] )[ 1 ] || '';
			return { id: atomic.getAttribute( 'data-interaction-id' ) || '', widget: base };
		}
		if ( ! holder ) {
			return { id: '', widget: '' };
		}
		var widget = holder.getAttribute( 'data-widget_type' ) || holder.getAttribute( 'data-element_type' ) || '';
		return { id: holder.getAttribute( 'data-id' ) || '', widget: widget.replace( /\.default$/, '' ) };
	}

	function snippet( el ) {
		var html = el.outerHTML || '';
		if ( html.length > 160 ) {
			var open = html.match( /^<[^>]*>/ );
			html = open ? open[ 0 ] : html;
			if ( html.length > 160 ) {
				html = html.slice( 0, 157 ) + '...';
			}
		}
		return html;
	}

	function settingsOf( el ) {
		var holder = el.closest ? el.closest( '[data-settings]' ) : null;
		if ( ! holder ) {
			return {};
		}
		try {
			return JSON.parse( holder.getAttribute( 'data-settings' ) ) || {};
		} catch ( e ) {
			return {};
		}
	}

	function sameSite( href ) {
		if ( ! href || /^(mailto|tel|javascript|data):/i.test( href ) || href.charAt( 0 ) === '#' ) {
			return false;
		}
		try {
			var home = new URL( data.homeUrl );
			var u = new URL( href, data.homeUrl );
			return u.host === home.host;
		} catch ( e ) {
			return false;
		}
	}

	function looksLikeFilename( alt, src ) {
		var a = norm( alt ).toLowerCase();
		if ( ! a ) {
			return false;
		}
		if ( /\.(jpe?g|png|gif|webp|avif|svg|bmp|tiff?)$/i.test( a ) ) {
			return true;
		}
		if ( /^(img|dsc|dscn|dcim|image|photo|pxl|screenshot|screen shot|zrzut ekranu|whatsapp image)[\s_-]*\d/i.test( a ) ) {
			return true;
		}
		if ( src ) {
			var base = src.split( '?' )[ 0 ].split( '/' ).pop().replace( /\.[a-z0-9]+$/i, '' ).replace( /-\d+x\d+$/, '' ).toLowerCase();
			if ( base && base.length > 3 && /[-_]/.test( base ) && a === base ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Runs the content checks.
	 *
	 * @param {Element} root Elementor document wrapper ([data-elementor-id]).
	 * @param {Object}  opts { part: bool, template: string }
	 * @return {Array} Issues.
	 */
	function run( root, opts ) {
		opts = opts || {};
		var doc = root.ownerDocument;
		var issues = [];

		function add( code, el, detail ) {
			if ( ! data.defs[ code ] ) {
				return;
			}
			var info = el ? elementorInfo( el, root ) : { id: '', widget: '' };
			issues.push( {
				code: code,
				element: info.id,
				widget: info.widget,
				snippet: el ? snippet( el ) : '',
				detail: detail || '',
				node: el || null
			} );
		}

		function all( sel ) {
			return Array.prototype.filter.call( root.querySelectorAll( sel ), function ( el ) {
				return ! isEditorUi( el );
			} );
		}

		// Images.
		all( 'img' ).forEach( function ( img ) {
			var role = ( img.getAttribute( 'role' ) || '' ).toLowerCase();
			if ( isAriaHidden( img, root ) || role === 'presentation' || role === 'none' ) {
				return;
			}
			var src = img.getAttribute( 'src' ) || img.getAttribute( 'data-src' ) || '';
			if ( ! img.hasAttribute( 'alt' ) ) {
				add( 'img_alt_missing', img, src.split( '?' )[ 0 ].split( '/' ).pop() );
			} else if ( looksLikeFilename( img.getAttribute( 'alt' ), src ) ) {
				add( 'img_alt_filename', img, img.getAttribute( 'alt' ) );
			}
			if ( ! /\.svg(\?|$)/i.test( src ) && src.indexOf( 'data:' ) !== 0 && ( ! img.getAttribute( 'width' ) || ! img.getAttribute( 'height' ) ) ) {
				add( 'img_no_dimensions', img, src.split( '?' )[ 0 ].split( '/' ).pop() );
			}
		} );

		// Links.
		var internal = 0;
		var vague = data.vague || [];
		var newTab = data.newTab || [];
		all( 'a' ).forEach( function ( a ) {
			var href = a.getAttribute( 'href' );
			var role = ( a.getAttribute( 'role' ) || '' ).toLowerCase();
			var hidden = isAriaHidden( a, root );
			var name = accessibleName( a, doc );

			if ( href === null ) {
				if ( role !== 'button' && ! hidden && name && a.getAttribute( 'tabindex' ) !== null ) {
					add( 'link_fake', a, '' );
				}
				return;
			}
			if ( sameSite( href ) ) {
				internal++;
			}
			if ( hidden ) {
				return;
			}
			var h = href.trim();
			if ( role !== 'button' && ( h === '' || h === '#' || /^javascript:/i.test( h ) ) ) {
				add( 'link_fake', a, h || '(empty)' );
			}
			if ( ! name ) {
				add( 'link_no_name', a, h );
				return;
			}
			var lower = name.toLowerCase().replace( /[.…:!?»›→>\s]+$/u, '' ).replace( /^[«‹←<\s]+/u, '' );
			if ( vague.indexOf( lower ) !== -1 ) {
				add( 'link_vague', a, name );
			}
			if ( ( a.getAttribute( 'target' ) || '' ).toLowerCase() === '_blank' ) {
				var full = ( name + ' ' + ( a.getAttribute( 'title' ) || '' ) + ' ' + ( a.getAttribute( 'aria-describedby' ) ? subtreeText( byId( doc, a.getAttribute( 'aria-describedby' ) ) || doc.createElement( 'span' ) ) : '' ) ).toLowerCase();
				var warned = newTab.some( function ( w ) {
					return full.indexOf( w ) !== -1;
				} );
				if ( ! warned ) {
					add( 'new_tab_no_warning', a, name );
				}
			}
		} );

		// Buttons.
		all( 'button, [role="button"], input[type="submit"], input[type="button"], input[type="reset"], input[type="image"]' ).forEach( function ( b ) {
			if ( b.tagName.toLowerCase() === 'a' && b.hasAttribute( 'href' ) && accessibleName( b, doc ) ) {
				return;
			}
			if ( isAriaHidden( b, root ) ) {
				return;
			}
			if ( ! accessibleName( b, doc ) && ! ( b.tagName.toLowerCase() === 'a' && b.hasAttribute( 'href' ) ) ) {
				add( 'button_no_name', b, '' );
			}
		} );

		// Headings.
		var headings = all( 'h1, h2, h3, h4, h5, h6, [role="heading"][aria-level]' );
		var prev = 0;
		var h1 = [];
		headings.forEach( function ( h ) {
			if ( isAriaHidden( h, root ) ) {
				return;
			}
			var level = /^h[1-6]$/i.test( h.tagName ) ? parseInt( h.tagName.charAt( 1 ), 10 ) : parseInt( h.getAttribute( 'aria-level' ), 10 ) || 2;
			var text = accessibleName( h, doc );
			if ( ! text ) {
				add( 'heading_empty', h, 'H' + level );
				return;
			}
			if ( level === 1 ) {
				h1.push( h );
			}
			if ( prev && level > prev + 1 ) {
				add( 'heading_skip', h, 'H' + prev + ' → H' + level + ': ' + text.slice( 0, 80 ) );
			}
			prev = level;
		} );
		if ( ! opts.part ) {
			if ( h1.length > 1 ) {
				h1.slice( 1 ).forEach( function ( h ) {
					add( 'h1_multiple', h, accessibleName( h, doc ).slice( 0, 80 ) );
				} );
			} else if ( h1.length === 0 ) {
				if ( opts.template === 'elementor_canvas' || opts.template === 'elementor_header_footer' ) {
					add( 'h1_missing', null, opts.template );
				} else {
					add( 'h1_not_in_content', null, '' );
				}
			}
		}

		// Frames and media.
		all( 'iframe' ).forEach( function ( f ) {
			if ( isAriaHidden( f, root ) ) {
				return;
			}
			if ( ! norm( f.getAttribute( 'title' ) ) && ! norm( f.getAttribute( 'aria-label' ) ) && ! f.getAttribute( 'aria-labelledby' ) ) {
				var src = f.getAttribute( 'src' ) || f.getAttribute( 'data-src' ) || f.getAttribute( 'data-lazy-load' ) || '';
				add( 'iframe_no_title', f, src.split( '?' )[ 0 ] );
			}
			var fsrc = f.getAttribute( 'src' ) || '';
			if ( /[?&]autoplay=1/.test( fsrc ) && ! /[?&](mute|muted)=1/.test( fsrc ) ) {
				add( 'media_autoplay', f, fsrc.split( '?' )[ 0 ] );
			}
		} );
		all( 'video[autoplay], audio[autoplay]' ).forEach( function ( m ) {
			if ( m.tagName.toLowerCase() === 'audio' || ! m.hasAttribute( 'muted' ) ) {
				add( 'media_autoplay', m, '' );
			}
		} );
		all( '[data-widget_type^="video"]' ).forEach( function ( w ) {
			var s = settingsOf( w );
			if ( s.autoplay === 'yes' && s.mute !== 'yes' && ! w.querySelector( 'video[autoplay], iframe[src*="autoplay=1"]' ) ) {
				add( 'media_autoplay', w, s.video_type || '' );
			}
		} );

		// Carousels and sliders.
		all( '[data-settings]' ).forEach( function ( w ) {
			var type = w.getAttribute( 'data-widget_type' ) || '';
			if ( ! /carousel|slides|slider|testimonial|gallery|reviews|loop-carousel/i.test( type ) ) {
				return;
			}
			var s = settingsOf( w );
			if ( s.autoplay === 'yes' || s.autoplay === true ) {
				add( 'carousel_autoplay', w, type.replace( /\.default$/, '' ) );
			}
		} );

		// Keyboard.
		all( '[tabindex]' ).forEach( function ( el ) {
			if ( parseInt( el.getAttribute( 'tabindex' ), 10 ) > 0 ) {
				add( 'positive_tabindex', el, 'tabindex=' + el.getAttribute( 'tabindex' ) );
			}
		} );
		all( '[aria-hidden="true"]' ).forEach( function ( el ) {
			var focusables = [ el ].concat( Array.prototype.slice.call( el.querySelectorAll( FOCUSABLE ) ) );
			for ( var i = 0; i < focusables.length; i++ ) {
				var f = focusables[ i ];
				if ( ! f.matches( FOCUSABLE ) || f.hasAttribute( 'disabled' ) || f.getAttribute( 'tabindex' ) === '-1' || isEditorUi( f ) ) {
					continue;
				}
				if ( f.tagName.toLowerCase() === 'a' && f.closest( '[inert]' ) ) {
					continue;
				}
				add( 'aria_hidden_focusable', f, '' );
				break;
			}
		} );

		// Duplicate IDs referenced by labels/ARIA.
		var referenced = {};
		all( 'label[for]' ).forEach( function ( l ) {
			referenced[ l.getAttribute( 'for' ) ] = true;
		} );
		all( '[aria-labelledby], [aria-describedby], [aria-controls]' ).forEach( function ( el ) {
			[ 'aria-labelledby', 'aria-describedby', 'aria-controls' ].forEach( function ( attr ) {
				( el.getAttribute( attr ) || '' ).split( /\s+/ ).forEach( function ( id ) {
					if ( id ) {
						referenced[ id ] = true;
					}
				} );
			} );
		} );
		var seen = {};
		all( '[id]' ).forEach( function ( el ) {
			var id = el.getAttribute( 'id' );
			if ( ! referenced[ id ] ) {
				return;
			}
			if ( seen[ id ] ) {
				if ( seen[ id ] === 1 ) {
					add( 'duplicate_id', el, '#' + id );
				}
				seen[ id ]++;
			} else {
				seen[ id ] = 1;
			}
		} );

		// Forms.
		all( 'input, select, textarea' ).forEach( function ( f ) {
			var type = ( f.getAttribute( 'type' ) || 'text' ).toLowerCase();
			if ( [ 'hidden', 'submit', 'button', 'reset', 'image' ].indexOf( type ) !== -1 || isAriaHidden( f, root ) ) {
				return;
			}
			// Honeypot fields are hidden from everyone on purpose.
			if ( f.closest( '.elementor-field-type-honeypot' ) || /honeypot/i.test( f.getAttribute( 'name' ) || '' ) ) {
				return;
			}
			if ( ! accessibleName( f, doc ) ) {
				add( 'form_no_label', f, f.getAttribute( 'placeholder' ) ? 'placeholder: ' + f.getAttribute( 'placeholder' ) : ( f.getAttribute( 'name' ) || '' ) );
			}
		} );

		// Tables.
		all( 'table' ).forEach( function ( t ) {
			var role = ( t.getAttribute( 'role' ) || '' ).toLowerCase();
			if ( role === 'presentation' || role === 'none' ) {
				return;
			}
			if ( t.querySelectorAll( 'tr' ).length > 1 && ! t.querySelector( 'th, [role="columnheader"], [role="rowheader"]' ) ) {
				add( 'table_no_headers', t, '' );
			}
		} );

		// Content (pages only).
		if ( ! opts.part ) {
			if ( data.thinWords > 0 ) {
				var words = norm( subtreeText( root ) ).split( ' ' ).filter( function ( w ) {
					return /[\p{L}\p{N}]/u.test( w );
				} ).length;
				if ( words < data.thinWords ) {
					var wp18 = window.wp.i18n;
					// translators: %d: number of words.
					var label = wp18._n( '%d word', '%d words', words, 'lintora' );
					add( 'thin_content', null, wp18.sprintf( label, words ) );
				}
			}
			if ( internal === 0 ) {
				add( 'no_internal_links', null, '' );
			}
		}

		return issues;
	}

	/**
	 * Checks on the full published page (theme included).
	 *
	 * @param {Document} doc     Parsed page.
	 * @param {string}   pageUrl URL that was loaded.
	 * @return {Array} Issues.
	 */
	function runPage( doc, pageUrl ) {
		var issues = [];
		function add( code, detail ) {
			if ( data.defs[ code ] ) {
				issues.push( { code: code, element: '', widget: '', snippet: '', detail: detail || '' } );
			}
		}

		var titleEl = doc.querySelector( 'head title' ) || doc.querySelector( 'title' );
		var title = titleEl ? norm( titleEl.textContent ) : '';
		if ( ! title ) {
			add( 'p_title_missing' );
		} else if ( title.length < 15 || title.length > 65 ) {
			add( 'p_title_length', title.length + ': ' + title.slice( 0, 120 ) );
		}

		var desc = doc.querySelector( 'meta[name="description" i]' );
		var d = desc ? norm( desc.getAttribute( 'content' ) ) : '';
		if ( ! d ) {
			add( 'p_meta_desc_missing' );
		} else if ( d.length < 50 || d.length > 160 ) {
			add( 'p_meta_desc_length', d.length + ': ' + d.slice( 0, 120 ) );
		}

		if ( ! norm( doc.documentElement.getAttribute( 'lang' ) ) && ! norm( doc.documentElement.getAttribute( 'xml:lang' ) ) ) {
			add( 'p_lang_missing' );
		}

		var h1 = Array.prototype.filter.call( doc.querySelectorAll( 'body h1' ), function ( h ) {
			return ! isAriaHidden( h, doc.body ) && norm( subtreeText( h ) );
		} );
		if ( h1.length === 0 ) {
			add( 'p_h1_missing' );
		} else if ( h1.length > 1 ) {
			add( 'p_h1_multiple', h1.map( function ( h ) {
				return norm( subtreeText( h ) ).slice( 0, 50 );
			} ).join( ' | ' ) );
		}

		var robots = Array.prototype.map.call( doc.querySelectorAll( 'meta[name="robots" i], meta[name="googlebot" i]' ), function ( m ) {
			return ( m.getAttribute( 'content' ) || '' ).toLowerCase();
		} ).join( ',' );
		if ( /noindex/.test( robots ) ) {
			add( 'p_noindex', robots );
		}

		var canon = doc.querySelector( 'link[rel="canonical" i]' );
		if ( canon && pageUrl ) {
			try {
				var c = new URL( canon.getAttribute( 'href' ), pageUrl );
				var p = new URL( pageUrl );
				var strip = function ( u ) {
					return ( u.host + u.pathname ).replace( /\/$/, '' ).toLowerCase();
				};
				if ( strip( c ) !== strip( p ) ) {
					add( 'p_canonical_other', c.href );
				}
			} catch ( e ) {}
		}

		var vp = doc.querySelector( 'meta[name="viewport" i]' );
		if ( vp ) {
			var content = ( vp.getAttribute( 'content' ) || '' ).toLowerCase().replace( /\s+/g, '' );
			var max = content.match( /maximum-scale=([\d.]+)/ );
			if ( /user-scalable=(no|0)(,|$)/.test( content ) || ( max && parseFloat( max[ 1 ] ) < 2 ) ) {
				add( 'p_zoom_disabled', content );
			}
		}

		return issues;
	}

	/**
	 * Finds the root of an Elementor document in a parsed or live document.
	 */
	function findRoot( doc, postId ) {
		return doc.querySelector( '[data-elementor-id="' + String( postId ).replace( /[^0-9]/g, '' ) + '"]' ) || doc.querySelector( '[data-elementor-id]' ) || doc.body;
	}

	function counts( issues ) {
		var c = { error: 0, warning: 0, notice: 0 };
		issues.forEach( function ( i ) {
			var d = data.defs[ i.code ];
			if ( d ) {
				c[ d.severity ]++;
			}
		} );
		return c;
	}

	function inCategory( code, cat ) {
		var d = data.defs[ code ];
		if ( ! d || ! cat ) {
			return !! d;
		}
		return d.category === cat || d.category === 'both';
	}

	/**
	 * Issues ready to be stored (no DOM references).
	 */
	function serialize( issues ) {
		return issues.map( function ( i ) {
			return { code: i.code, element: i.element, widget: i.widget, snippet: i.snippet, detail: i.detail };
		} );
	}

	window.LintoraChecks = {
		run: run,
		runPage: runPage,
		findRoot: findRoot,
		counts: counts,
		inCategory: inCategory,
		serialize: serialize,
		defs: data.defs,
		severityOrder: { error: 0, warning: 1, notice: 2 }
	};
}( window ) );
