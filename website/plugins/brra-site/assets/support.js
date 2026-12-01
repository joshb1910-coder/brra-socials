/* Bury & Rochdale RA: interactive "How we support match officials" section.
   Enhances server-rendered panels (without JS they show as a plain list).
   data-mode="ring": six round badges on a circle around a centre hub.
   data-mode="wheel": a wheel of six labelled segments with a centre hub.
   Either way, choosing one turns it to the top and shows its icon in the middle. */
( function () {
	var NS = 'http://www.w3.org/2000/svg';
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var uid = 0;

	function el( tag, attrs, parent ) {
		var n = document.createElementNS( NS, tag );
		for ( var k in attrs ) { n.setAttribute( k, attrs[ k ] ); }
		if ( parent ) { parent.appendChild( n ); }
		return n;
	}
	function xy( a, r ) { var t = a * Math.PI / 180; return [ 200 + r * Math.cos( t ), 200 + r * Math.sin( t ) ]; }
	function pt( a, r ) { var p = xy( a, r ); return p[ 0 ].toFixed( 2 ) + ' ' + p[ 1 ].toFixed( 2 ); }
	function nearest( cur, target ) { var d = ( ( target - cur ) % 360 + 540 ) % 360 - 180; return cur + d; }
	function pop( node ) { if ( reduce ) { return; } node.classList.remove( 'is-pop' ); void node.getBoundingClientRect(); node.classList.add( 'is-pop' ); }
	function iconSvg( html ) { return '<svg viewBox="0 0 48 48" aria-hidden="true" focusable="false" class="brra-sup__icon">' + html + '</svg>'; }

	function init( root ) {
		var panels = Array.prototype.slice.call( root.querySelectorAll( '.brra-sup__panel' ) );
		var stage = root.querySelector( '.brra-sup__stage' );
		if ( ! panels.length || ! stage ) { return; }
		var mode = root.getAttribute( 'data-mode' ) === 'wheel' ? 'wheel' : 'ring';
		var n = panels.length, step = 360 / n, id = 'brra-sup-' + ( ++uid ), active = -1, tabs = [], counters = [], rot = 0;
		var icons = panels.map( function ( p ) { var s = p.querySelector( 'h3 svg' ); return s ? s.innerHTML : ''; } );
		var labels = panels.map( function ( p ) { return p.getAttribute( 'data-label' ) || p.querySelector( 'h3' ).textContent; } );

		panels.forEach( function ( p, i ) {
			p.id = p.id || id + '-panel-' + i;
			p.setAttribute( 'role', 'tabpanel' );
			p.setAttribute( 'aria-labelledby', id + '-tab-' + i );
		} );

		var svg = el( 'svg', { viewBox: '0 0 400 400', focusable: 'false' } );
		stage.appendChild( svg );
		var spinner, hub, hubIcon, hubLabel;

		if ( mode === 'ring' ) {
			svg.setAttribute( 'aria-hidden', 'true' );
			el( 'circle', { 'class': 'brra-sup__orbit', cx: 200, cy: 200, r: 150 }, svg );
			el( 'path', { 'class': 'brra-sup__spoke', d: 'M200 112 V92' }, svg );
			spinner = document.createElement( 'div' );
			spinner.className = 'brra-sup__ring';
			stage.appendChild( spinner );
			labels.forEach( function ( label, i ) {
				var a = ( -90 + step * i ) * Math.PI / 180, b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'brra-sup__chip';
				b.style.left = ( 50 + 37.5 * Math.cos( a ) ) + '%';
				b.style.top = ( 50 + 37.5 * Math.sin( a ) ) + '%';
				b.innerHTML = iconSvg( icons[ i ] ) + '<span class="brra-sup__chip-label"></span>';
				b.querySelector( 'span' ).textContent = label;
				spinner.appendChild( b );
				tabs.push( b );
				counters.push( b );
			} );
			hub = document.createElement( 'div' );
			hub.className = 'brra-sup__hub';
			hub.setAttribute( 'aria-hidden', 'true' );
			hub.innerHTML = '<div class="brra-sup__hubin"><span class="brra-sup__hubicon"></span><span class="brra-sup__hublabel"></span></div>';
			stage.appendChild( hub );
			hubIcon = hub.querySelector( '.brra-sup__hubicon' );
			hubLabel = hub.querySelector( '.brra-sup__hublabel' );
		} else {
			spinner = el( 'g', { 'class': 'brra-sup__wheel' }, svg );
			var R = 184, r = 90, gap = 1.3;
			labels.forEach( function ( label, i ) {
				var a = -90 + step * i, a0 = a - step / 2 + gap, a1 = a + step / 2 - gap;
				var g = el( 'g', { 'class': 'brra-sup__seg' }, spinner );
				el( 'path', { d: 'M' + pt( a0, R ) + ' A' + R + ' ' + R + ' 0 0 1 ' + pt( a1, R ) + ' L' + pt( a1, r ) + ' A' + r + ' ' + r + ' 0 0 0 ' + pt( a0, r ) + ' Z' }, g );
				var c = xy( a, 138 );
				var lab = el( 'g', { 'class': 'brra-sup__seglab' }, g );
				var words = label.split( ' ' ), lines = words.length > 1 && label.length > 11 ? [ words[ 0 ], words.slice( 1 ).join( ' ' ) ] : [ label ];
				var top = c[ 1 ] - ( 38 + lines.length * 16 ) / 2;
				var ig = el( 'g', { 'class': 'brra-sup__icon', transform: 'translate(' + ( c[ 0 ] - 17 ) + ',' + top + ') scale(' + ( 34 / 48 ) + ')' }, lab );
				ig.innerHTML = icons[ i ];
				lines.forEach( function ( line, j ) {
					var t = el( 'text', { x: c[ 0 ], y: top + 51 + j * 16, 'text-anchor': 'middle' }, lab );
					t.textContent = line;
				} );
				tabs.push( g );
				counters.push( lab );
			} );
			el( 'circle', { 'class': 'brra-sup__hubdisc', cx: 200, cy: 200, r: 78 }, svg );
			hub = el( 'g', { 'class': 'brra-sup__hubicon' }, svg );
			hubIcon = el( 'g', { 'class': 'brra-sup__icon', transform: 'translate(164,164) scale(1.5)' }, hub );
		}

		var hint = document.createElement( 'p' );
		hint.className = 'brra-sup__hint';
		hint.textContent = root.getAttribute( 'data-hint' ) || 'Tap one to find out more';
		stage.parentNode.appendChild( hint );

		var list = mode === 'ring' ? spinner : svg;
		list.setAttribute( 'role', 'tablist' );
		list.setAttribute( 'aria-label', root.getAttribute( 'data-tablist-label' ) || 'Ways we support match officials' );

		tabs.forEach( function ( t, i ) {
			t.id = id + '-tab-' + i;
			t.setAttribute( 'role', 'tab' );
			t.setAttribute( 'aria-controls', panels[ i ].id );
			if ( mode === 'wheel' ) { t.setAttribute( 'aria-label', labels[ i ] ); }
			t.addEventListener( 'click', function () { select( i ); } );
			t.addEventListener( 'keydown', function ( e ) {
				var k = e.key, to = null;
				if ( k === 'ArrowRight' || k === 'ArrowDown' ) { to = ( i + 1 ) % n; }
				else if ( k === 'ArrowLeft' || k === 'ArrowUp' ) { to = ( i - 1 + n ) % n; }
				else if ( k === 'Home' ) { to = 0; } else if ( k === 'End' ) { to = n - 1; }
				else if ( mode === 'wheel' && ( k === 'Enter' || k === ' ' ) ) { e.preventDefault(); select( i ); return; }
				if ( to === null ) { return; }
				e.preventDefault(); select( to ); tabs[ to ].focus();
			} );
		} );

		function select( i ) {
			if ( i === active ) { return; }
			active = i;
			tabs.forEach( function ( t, j ) {
				t.setAttribute( 'aria-selected', j === i ? 'true' : 'false' );
				t.setAttribute( 'tabindex', j === i ? '0' : '-1' );
			} );
			panels.forEach( function ( p, j ) { p.classList.toggle( 'is-active', j === i ); } );
			rot = nearest( rot, -step * i );
			spinner.style.transform = 'rotate(' + rot + 'deg)';
			counters.forEach( function ( c ) { c.style.setProperty( '--counter', ( -rot ) + 'deg' ); } );
			if ( mode === 'ring' ) {
				hubIcon.innerHTML = iconSvg( icons[ i ] );
				hubLabel.textContent = labels[ i ];
				pop( hub.firstChild );
			} else {
				hubIcon.innerHTML = icons[ i ];
				pop( hub );
			}
		}

		root.classList.add( 'is-live' );
		select( 0 );
	}

	function boot() { Array.prototype.forEach.call( document.querySelectorAll( '.brra-sup' ), init ); }
	if ( document.readyState === 'loading' ) { document.addEventListener( 'DOMContentLoaded', boot ); } else { boot(); }
} )();
