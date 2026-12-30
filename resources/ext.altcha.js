;( function () {
	'use strict';

	const solutionTime = payload => {
		if ( typeof payload !== 'string' || payload === '' ) {
			return null;
		}
		try {
			const decoded = JSON.parse( atob( payload ) );
			const time = decoded.solution?.time;
			return typeof time === 'number' && Number.isFinite( time ) && time >= 0
				? Math.round( time * 1000 )
				: null;
		} catch ( error ) {
			return null;
		}
	};

	const initialize = field => {
		const form = field.form;
		const widget = form?.querySelector( 'altcha-widget' );
		const honeypot = form?.querySelector( 'input[name="altcha_website"]' );
		const captchaId = form?.querySelector( 'input[name="captchaId"], input[name="wpCaptchaId"]' );
		if ( !form || !widget || !honeypot || !captchaId ) {
			return;
		}

		const renderedAt = performance.now();
		const counts = { mouse: 0, focus: 0, key: 0 };
		let solveStarted = null;
		let solveDuration = null;
		const increment = name => {
			if ( counts[name] < 1000000 ) {
				counts[name]++;
			}
		};

		form.addEventListener( 'mousemove', () => increment( 'mouse' ), { passive: true } );
		form.addEventListener( 'focusin', () => increment( 'focus' ), { passive: true } );
		form.addEventListener( 'keydown', () => increment( 'key' ), { passive: true } );

		const recordVerified = event => {
			let duration = solutionTime( event.detail?.payload );
			if ( duration === null && solveStarted !== null ) {
				duration = Math.round( performance.now() - solveStarted );
			}
			if ( duration !== null ) {
				solveDuration = Math.max( 0, Math.min( 3600000, duration ) );
			}
		};
		widget.addEventListener( 'statechange', event => {
			if ( event.detail?.state === 'verifying' ) {
				solveStarted = performance.now();
			} else if ( event.detail?.state === 'verified' ) {
				recordVerified( event );
			}
		} );
		widget.addEventListener( 'verified', recordVerified );

		form.addEventListener( 'submit', () => {
			if ( solveDuration === null ) {
				const input = widget.shadowRoot?.querySelector( 'input[type="hidden"]' );
				solveDuration = solutionTime( input?.value ) ?? 0;
			}
			let signature = '';
			try {
				const challenge = JSON.parse( widget.getAttribute( 'challenge' ) || '{}' );
				if ( typeof challenge.signature === 'string' ) {
					signature = challenge.signature;
				}
			} catch ( error ) {
				field.value = '';
				return;
			}
			const render = Math.max( 0, Math.min( 3600000, Math.round( performance.now() - renderedAt ) ) );
			field.value = JSON.stringify( {
				v: 1,
				id: captchaId.value,
				challenge: signature,
				render: render,
				solve: solveDuration,
				mouse: counts.mouse,
				focus: counts.focus,
				key: counts.key,
				honeypot: honeypot.value === '' ? 0 : 1
			} );
		}, true );
	};

	const start = () => {
		document.querySelectorAll( 'input[name="altchaTelemetry"]' ).forEach( initialize );
	};
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start, { once: true } );
	} else {
		start();
	}
}() );
