/**
 * MERAF Automated Blogger, on Posts → Automated Blogger: the Copy buttons,
 * buttons that ask before they act, parts of a form shown only for one
 * choice (the plan's weekly and monthly fields, the call to action's page
 * on this website or another's), and "Generate with
 * Claude" (or the AI provider chosen in Settings): its modal, and the wait
 * for the proposal; the modal before research again on a schedule is
 * turned on, and "Run now"'s, which asks what to research again; and the
 * Plans tab's cards, which slide open and closed.
 *
 * The clipboard API needs a secure page; elsewhere the text is selected and
 * copied the older way, and stays selected if even that is refused, so a
 * person can copy it by hand. Without the script every field shows and
 * nothing is asked: the forms still work.
 */
( function () {
	'use strict';

	function announce( button, text ) {
		var status = button.parentNode.querySelector( '.mb-copy-status' );
		if ( status ) {
			status.textContent = text;
		}
	}

	function copied( button ) {
		var label = button.textContent;
		var done = button.getAttribute( 'data-mb-copied' ) || label;
		button.textContent = done;
		announce( button, done );
		window.setTimeout( function () {
			button.textContent = label;
			announce( button, '' );
		}, 2000 );
	}

	function selectAndCopy( button, target ) {
		var range = document.createRange();
		var selection = window.getSelection();
		range.selectNodeContents( target );
		selection.removeAllRanges();
		selection.addRange( range );
		try {
			if ( document.execCommand( 'copy' ) ) {
				copied( button );
			}
		} catch ( e ) {
			// Left selected for copying by hand.
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-mb-copy]' ) : null;
		if ( ! button ) {
			return;
		}

		var target = document.getElementById( button.getAttribute( 'data-mb-copy' ) );
		if ( ! target ) {
			return;
		}

		var text = target.textContent;
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then(
				function () {
					copied( button );
				},
				function () {
					selectAndCopy( button, target );
				}
			);
			return;
		}

		selectAndCopy( button, target );
	} );

	// Buttons that ask first, such as Delete.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-mb-confirm]' ) : null;
		if ( button && ! window.confirm( button.getAttribute( 'data-mb-confirm' ) ) ) {
			event.preventDefault();
		}
	} );

	// Parts shown for one choice of a radio group: data-mb-show="name=value".
	function toggleParts() {
		document.querySelectorAll( '[data-mb-show]' ).forEach( function ( part ) {
			var rule = part.getAttribute( 'data-mb-show' ).split( '=' );
			var checked = document.querySelector( 'input[type="radio"][name="' + rule[0] + '"]:checked' );
			part.hidden = ! checked || checked.value !== rule[1];
		} );
	}

	document.addEventListener( 'change', function ( event ) {
		if ( event.target && 'radio' === event.target.type ) {
			toggleParts();
		}
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', toggleParts );
	} else {
		toggleParts();
	}

	/*
	 * "Generate with Claude". The button is a link that opens Claude with the
	 * request typed in; with the script, a modal first says what the task
	 * costs. Opening Claude notes the request here, and the page waits for
	 * Claude's proposal, reloading at it when it arrives.
	 *
	 * With another AI provider (the dialog's data-mb-site), the button is a
	 * form, and Start asks the website to send the request itself; the page
	 * waits the same way, and stops with the provider's words if it fails.
	 */
	var data = window.merafBlogger || {};
	var dialog = document.getElementById( 'mb-generate-dialog' );
	var current = null;

	function post( action, body ) {
		var form = new window.FormData();
		form.append( 'action', action );
		form.append( '_ajax_nonce', data.nonce || '' );
		Object.keys( body || {} ).forEach( function ( key ) {
			form.append( key, body[ key ] );
		} );
		return window.fetch( data.ajax, { method: 'POST', body: form, credentials: 'same-origin' } ).then( function ( response ) {
			return response.json();
		} );
	}

	function box( button ) {
		return button.closest( '.mb-generate' );
	}

	function failed( button, message ) {
		var error = box( button ).querySelector( '.mb-generate-error' );
		var status = box( button ).querySelector( '.mb-generate-status' );
		if ( status ) {
			status.hidden = true;
		}
		if ( error ) {
			error.querySelector( '.mb-generate-error-text' ).textContent = message;
			error.hidden = false;
		}
	}

	function wait( button, since ) {
		var status = box( button ).querySelector( '.mb-generate-status' );
		var error = box( button ).querySelector( '.mb-generate-error' );
		var kind = button.getAttribute( 'data-mb-generate' );
		var anchor = button.getAttribute( 'data-mb-anchor' );
		var tries = 0;
		if ( status ) {
			status.hidden = false;
		}
		if ( error ) {
			error.hidden = true;
		}

		var timer = window.setInterval( function () {
			tries++;
			// Research can take a while: give up after 45 minutes.
			if ( tries > 135 ) {
				window.clearInterval( timer );
				return;
			}
			post( 'meraf_blogger_generate_status', {} ).then( function ( reply ) {
				var state = reply && reply.success && reply.data ? reply.data[ kind ] : null;
				if ( state && state.error ) {
					window.clearInterval( timer );
					failed( button, state.error );
					return;
				}
				if ( state && state.proposed >= since ) {
					window.clearInterval( timer );
					window.location.hash = anchor;
					window.location.reload();
				}
			} ).catch( function () {} );
		}, 20000 );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-mb-generate]' ) : null;
		if ( ! button || ! dialog || 'function' !== typeof dialog.showModal ) {
			return; // Without a modal, the link opens Claude directly.
		}
		event.preventDefault();
		current = button;
		dialog.querySelector( '.mb-dialog-what' ).textContent = button.getAttribute( 'data-mb-what' );
		if ( ! dialog.hasAttribute( 'data-mb-site' ) ) {
			dialog.querySelector( '#mb-dialog-prompt' ).textContent = button.getAttribute( 'data-mb-prompt' );
			dialog.querySelector( '.mb-dialog-open' ).setAttribute( 'href', button.getAttribute( 'href' ) );
		}
		dialog.showModal();
	} );

	if ( dialog ) {
		dialog.querySelector( '.mb-dialog-open' ).addEventListener( 'click', function () {
			var button = current;
			var since = Math.floor( Date.now() / 1000 ) - 5;
			var site = dialog.hasAttribute( 'data-mb-site' );
			dialog.close();
			if ( ! button ) {
				return;
			}
			post( 'meraf_blogger_generate', { kind: button.getAttribute( 'data-mb-generate' ) } ).then( function ( reply ) {
				var kind = button.getAttribute( 'data-mb-generate' );
				if ( site && ! ( reply && reply.success ) ) {
					failed( button, reply && reply.data && reply.data.message ? reply.data.message : '' );
					return;
				}
				var noted = reply && reply.success && reply.data && reply.data[ kind ] ? reply.data[ kind ].requested : since;
				wait( button, noted );
			} ).catch( function () {
				wait( button, since );
			} );
		} );
	}

	// A request made before the page was opened: keep waiting for it.
	document.querySelectorAll( '[data-mb-generate]' ).forEach( function ( button ) {
		var status = box( button ).querySelector( '.mb-generate-status' );
		if ( status && ! status.hidden ) {
			wait( button, parseInt( button.getAttribute( 'data-mb-requested' ), 10 ) || 0 );
		}
	} );

	/*
	 * The Plans tab's plans (the owner, 19 Nov 2026): each a <details> card
	 * that slides open and closed. It runs between the two heights measured
	 * at that moment, so a click mid-slide turns it round from where it is.
	 * Without the script, or with reduced motion asked for, it opens and
	 * closes at once. A card the address's anchor points into opens first
	 * (Chrome does it itself; the others don't), so a link to a plan or its
	 * calendar lands on something that shows.
	 */
	var reduceMotion = window.matchMedia ? window.matchMedia( '(prefers-reduced-motion: reduce)' ) : null;

	function slidePlan( details, opening ) {
		var summary = details.querySelector( 'summary' );
		var style = window.getComputedStyle( details );
		var frame = [ 'borderTopWidth', 'borderBottomWidth', 'paddingTop', 'paddingBottom' ].reduce( function ( sum, name ) {
			return sum + ( parseFloat( style[ name ] ) || 0 );
		}, 0 );
		var start = details.offsetHeight;

		if ( details.mbSlide ) {
			details.mbSlide.cancel();
		}
		details.style.overflow = 'hidden';
		details.open = true;
		var end = opening ? details.offsetHeight : summary.offsetHeight + frame;

		var slide = details.animate( { height: [ start + 'px', end + 'px' ] }, { duration: 220, easing: 'ease-out' } );
		details.mbSlide = slide;
		details.mbOpening = opening;
		// A slide turned round is cancelled, and its cancel event comes
		// later: only the card's current slide may undo the clipping.
		slide.onfinish = function () {
			if ( details.mbSlide === slide ) {
				details.mbSlide = null;
				details.style.overflow = '';
				details.open = opening;
			}
		};
		slide.oncancel = function () {
			if ( details.mbSlide === slide ) {
				details.mbSlide = null;
				details.style.overflow = '';
			}
		};
	}

	document.querySelectorAll( 'details.mb-plan' ).forEach( function ( details ) {
		details.querySelector( 'summary' ).addEventListener( 'click', function ( event ) {
			if ( ( reduceMotion && reduceMotion.matches ) || 'function' !== typeof details.animate ) {
				return; // It opens and closes at once.
			}
			event.preventDefault();
			slidePlan( details, details.mbSlide ? ! details.mbOpening : ! details.open );
		} );
	} );

	function openPlanAt( hash ) {
		var target = hash && hash.length > 1 ? document.getElementById( decodeURIComponent( hash.slice( 1 ) ) ) : null;
		var details = target && target.closest ? target.closest( 'details.mb-plan' ) : null;
		if ( details && ! details.open ) {
			details.open = true;
			target.scrollIntoView();
		}
	}

	openPlanAt( window.location.hash );
	window.addEventListener( 'hashchange', function () {
		openPlanAt( window.location.hash );
	} );

	/*
	 * The calendars (the Dashboard's, and one in each plan's card): a day's
	 * slots are on the page already, hidden; choosing a day shows its own and
	 * moves the focus to them. Each calendar works within itself, as a page
	 * may hold several. Without the script each day is a link that reloads
	 * the page at that day.
	 */
	function chooseDay( calendar, link ) {
		var day = link.getAttribute( 'data-mb-day' );
		var panel = null;
		var none = calendar.querySelector( '.mb-day-none' );
		var add = calendar.querySelector( '.mb-day-add' );

		calendar.querySelectorAll( '.mb-cal-chosen' ).forEach( function ( cell ) {
			cell.classList.remove( 'mb-cal-chosen' );
		} );
		link.parentNode.classList.add( 'mb-cal-chosen' );

		calendar.querySelectorAll( '.mb-day' ).forEach( function ( section ) {
			section.hidden = true;
			if ( section.getAttribute( 'data-mb-day' ) === day ) {
				panel = section;
			}
		} );
		if ( ! panel ) {
			panel = none;
			none.querySelector( '.mb-day-title' ).textContent = link.getAttribute( 'data-mb-label' );
		}
		panel.hidden = false;

		// Adding a slot: from today on, on the day chosen.
		if ( add ) {
			add.hidden = day < add.getAttribute( 'data-mb-today' );
			var date = add.querySelector( 'input[name="date"]' );
			var label = add.querySelector( '.mb-day-add-label' );
			if ( date ) {
				date.value = day;
			}
			if ( label ) {
				label.textContent = link.getAttribute( 'data-mb-add' );
			}
		}

		// A reload, or the browser's back button, keeps this calendar's month and day.
		if ( window.history && window.history.replaceState ) {
			var url = new window.URL( window.location.href );
			var key = calendar.getAttribute( 'data-mb-cal' );
			if ( key ) {
				url.searchParams.set( 'cal', key );
			} else {
				url.searchParams.delete( 'cal' );
			}
			url.searchParams.set( 'month', calendar.getAttribute( 'data-mb-month' ) );
			url.searchParams.set( 'day', day );
			url.searchParams.delete( 'done' );
			url.hash = calendar.id + '-days';
			window.history.replaceState( null, '', url.toString() );
		}

		var title = panel.querySelector( '.mb-day-title' );
		title.focus( { preventScroll: true } );
		panel.scrollIntoView( { block: 'nearest' } );
	}

	document.querySelectorAll( '.mb-calendar' ).forEach( function ( calendar ) {
		calendar.addEventListener( 'click', function ( event ) {
			var link = event.target.closest ? event.target.closest( '.mb-cal-link' ) : null;
			if ( ! link || ! calendar.contains( link ) || event.metaKey || event.ctrlKey || event.shiftKey || 0 !== event.button ) {
				return; // A new tab keeps the link's own address.
			}
			event.preventDefault();
			chooseDay( calendar, link );
		} );
	} );
}() );
