// React 19's react-dom client keeps the React 18 element symbol to recognize
// elements created by an older React, and declares the React 19 symbol as
// well. It is a React 19 build, not a pre-19 copy to report.
( function ( exports ) {
	var LEGACY_ELEMENT = Symbol.for( "react.element" );
	var ELEMENT = Symbol.for( "react.transitional.element" );
	var internalInstanceKey = "__reactFiber$" + Math.random().toString( 36 ).slice( 2 );

	exports.createElement = function ( type, props ) {
		return {
			$$typeof: ELEMENT,
			type: type,
			props: props,
		};
	};

	exports.legacyCheck = function ( element ) {
		return element && element.$$typeof === LEGACY_ELEMENT;
	};
}( {} ) );
