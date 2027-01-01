// A bundle that inlines React 18's react-dom next to a library such as
// react-is@19, which lists both element symbols without inlining React 19.
// There is no React 19 internals reference, so the react-dom copy must still
// be reported.
( function ( exports ) {
	var LEGACY_ELEMENT = Symbol.for( "react.element" );
	var TRANSITIONAL_ELEMENT = Symbol.for( "react.transitional.element" );
	var internalInstanceKey = "__reactFiber$" + Math.random().toString( 36 ).slice( 2 );

	exports.createElement = function ( type, props ) {
		return { $$typeof: LEGACY_ELEMENT, type: type, props: props };
	};

	exports.isValidElement = function ( object ) {
		return object && object.$$typeof === TRANSITIONAL_ELEMENT;
	};
}( {} ) );
