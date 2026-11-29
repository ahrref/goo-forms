/**
 * Goo Forms — front end: conditional logic, pages, fresh token, double-submit guard.
 * No dependencies. The server repeats every check; this file only improves the experience.
 */
( function () {
	'use strict';

	function valuesOf( form ) {
		var out = {};
		form.querySelectorAll( '[name^="goo_f["]' ).forEach( function ( el ) {
			var m = /^goo_f\[(\d+)\](\[\])?$/.exec( el.name );
			if ( ! m || el.disabled ) {
				return;
			}
			var id = m[ 1 ];
			if ( el.type === 'checkbox' ) {
				out[ id ] = out[ id ] || [];
				if ( el.checked ) {
					out[ id ].push( el.value );
				}
			} else if ( el.type === 'radio' ) {
				if ( el.checked ) {
					out[ id ] = el.value;
				} else if ( ! ( id in out ) ) {
					out[ id ] = '';
				}
			} else {
				out[ id ] = el.value;
			}
		} );
		return out;
	}

	function ruleMatches( rule, values ) {
		var actual = values[ String( rule.fieldId ) ];
		var list = Array.isArray( actual ) ? actual : [ actual === undefined ? '' : String( actual ) ];
		var want = String( rule.value );
		var lw = want.toLowerCase();
		if ( rule.operator === 'isnot' ) {
			return list.indexOf( want ) === -1;
		}
		return list.some( function ( v ) {
			var lv = v.toLowerCase();
			switch ( rule.operator ) {
				case 'is':
					return v === want;
				case '>':
					return v !== '' && want !== '' && ! isNaN( v ) && ! isNaN( want ) && parseFloat( v ) > parseFloat( want );
				case '<':
					return v !== '' && want !== '' && ! isNaN( v ) && ! isNaN( want ) && parseFloat( v ) < parseFloat( want );
				case 'contains':
					return want !== '' && lv.indexOf( lw ) !== -1;
				case 'starts_with':
					return want !== '' && lv.indexOf( lw ) === 0;
				case 'ends_with':
					return want !== '' && lv.slice( -lw.length ) === lw;
			}
			return false;
		} );
	}

	function passes( logic, values ) {
		if ( ! logic || ! logic.rules || ! logic.rules.length ) {
			return true;
		}
		var any = logic.logicType === 'any';
		var match = any ? logic.rules.some( function ( r ) {
			return ruleMatches( r, values );
		} ) : logic.rules.every( function ( r ) {
			return ruleMatches( r, values );
		} );
		return logic.actionType === 'hide' ? ! match : match;
	}

	function setup( form ) {
		var cfgEl = form.querySelector( 'script.goo-config' );
		var cfg = {};
		try {
			cfg = JSON.parse( cfgEl ? cfgEl.textContent : '{}' );
		} catch ( e ) {}
		var logic = cfg.logic || {};
		var submit = form.querySelector( '.goo-submit' );
		var pages = Array.prototype.slice.call( form.querySelectorAll( '.goo-page' ) );
		var prev = form.querySelector( '.goo-prev' );
		var next = form.querySelector( '.goo-next' );
		var current = 0;

		function setShown( box, on ) {
			box.hidden = ! on;
			box.querySelectorAll( 'input,select,textarea' ).forEach( function ( el ) {
				el.disabled = ! on; // Disabled inputs are not validated and not sent.
			} );
		}

		function applyLogic() {
			// Repeat until stable: a field hidden by logic counts as empty for the fields that depend on it.
			for ( var pass = 0; pass < 10; pass++ ) {
				var values = valuesOf( form );
				var changed = false;
				Object.keys( logic ).forEach( function ( id ) {
					var box = form.querySelector( '.goo-field[data-field="' + id + '"]' );
					if ( ! box ) {
						return;
					}
					var on = passes( logic[ id ], values );
					if ( box.hidden === on ) {
						setShown( box, on );
						changed = true;
					}
				} );
				if ( ! changed ) {
					break;
				}
			}
			if ( submit && cfg.button ) {
				submit.dataset.logicHidden = passes( cfg.button, valuesOf( form ) ) ? '' : '1';
			}
			showPage( current, false );
		}

		function showPage( i, focus ) {
			current = Math.max( 0, Math.min( pages.length - 1, i ) );
			var last = current === pages.length - 1;
			pages.forEach( function ( p, n ) {
				p.hidden = pages.length > 1 && n !== current;
			} );
			if ( prev ) {
				prev.hidden = current === 0;
			}
			if ( next ) {
				next.hidden = last;
			}
			if ( submit ) {
				submit.hidden = ! last || submit.dataset.logicHidden === '1';
			}
			var bar = form.querySelector( '.goo-progress' );
			if ( bar ) {
				bar.querySelector( '.goo-progress-bar span' ).style.width = Math.round( ( ( current + 1 ) / pages.length ) * 100 ) + '%';
				bar.querySelector( '.goo-progress-text' ).textContent = ( cfg.step || '%1$s / %2$s' ).replace( '%1$s', current + 1 ).replace( '%2$s', pages.length ) + ( pages[ current ].dataset.title ? ' — ' + pages[ current ].dataset.title : '' );
			}
			if ( focus ) {
				form.scrollIntoView( { block: 'start', behavior: 'smooth' } );
			}
		}

		function pageValid( page ) {
			var ok = true;
			page.querySelectorAll( 'input,select,textarea' ).forEach( function ( el ) {
				if ( ok && ! el.disabled && ! el.checkValidity() ) {
					el.reportValidity();
					ok = false;
				}
			} );
			return ok;
		}

		form.addEventListener( 'input', applyLogic );
		form.addEventListener( 'change', applyLogic );
		if ( next ) {
			next.addEventListener( 'click', function () {
				if ( pageValid( pages[ current ] ) ) {
					showPage( current + 1, true );
				}
			} );
		}
		if ( prev ) {
			prev.addEventListener( 'click', function () {
				showPage( current - 1, true );
			} );
		}
		// Enter in a text input on an earlier page moves on instead of submitting.
		form.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' && e.target.tagName === 'INPUT' && current < pages.length - 1 ) {
				e.preventDefault();
				if ( next ) {
					next.click();
				}
			}
		} );

		// A page served from a cache carries an old token: fetch a fresh one on first use.
		var fresh = !! cfg.hasError;
		function refreshToken() {
			if ( fresh || ! cfg.tokenUrl || ! window.fetch ) {
				return;
			}
			fresh = true;
			fetch( cfg.tokenUrl, { credentials: 'same-origin', cache: 'no-store' } )
				.then( function ( r ) {
					return r.ok ? r.json() : null;
				} )
				.then( function ( d ) {
					if ( d && d.token ) {
						form.querySelector( '[name="goo_token"]' ).value = d.token;
					}
				} )
				.catch( function () {} );
		}
		form.addEventListener( 'focusin', refreshToken, { once: true } );
		form.addEventListener( 'pointerdown', refreshToken, { once: true } );

		var sent = false;
		form.addEventListener( 'submit', function ( e ) {
			if ( sent ) {
				e.preventDefault();
				return;
			}
			sent = true;
			if ( submit ) {
				submit.setAttribute( 'aria-busy', 'true' );
				submit.textContent = cfg.sending || submit.textContent;
			}
		} );
		window.addEventListener( 'pageshow', function ( e ) {
			if ( e.persisted ) {
				sent = false;
			}
		} );

		// Open the page that holds the first error.
		var bad = form.querySelector( '.goo-has-error' );
		if ( bad ) {
			current = Math.max( 0, pages.indexOf( bad.closest( '.goo-page' ) ) );
		}
		applyLogic();
	}

	function boot() {
		document.querySelectorAll( 'form.goo-form' ).forEach( setup );
		var done = document.querySelector( '.goo-form-wrap .goo-success' );
		if ( done ) {
			done.focus();
			// Drop the one-time ticket from the address bar.
			try {
				var u = new URL( window.location.href );
				u.searchParams.delete( 'goo_done' );
				window.history.replaceState( null, '', u.toString() );
			} catch ( e ) {}
		}
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
