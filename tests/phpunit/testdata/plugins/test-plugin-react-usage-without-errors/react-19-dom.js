// React 19's react-dom client keeps the React 18 element symbol to recognize
// elements created by an older React, and declares the React 19 symbol as
// well. It is a React 19 build, not a pre-19 copy to report.
( function ( exports ) {
	var LEGACY_ELEMENT = Symbol.for( "react.element" );
	var ELEMENT = Symbol.for( "react.transitional.element" );
	var internalInstanceKey = "__reactFiber$" + Math.random().toString( 36 ).slice( 2 );
	var internals = React.__CLIENT_INTERNALS_DO_NOT_USE_OR_WARN_USERS_THEY_CANNOT_UPGRADE;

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
