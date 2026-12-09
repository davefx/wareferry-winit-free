/* global wfwinitSettings */
( function () {
	'use strict';

	var button = document.getElementById( 'wfwinit-test-connection' );
	var result = document.getElementById( 'wfwinit-test-connection-result' );

	if ( ! button || ! result || 'undefined' === typeof wfwinitSettings ) {
		return;
	}

	button.addEventListener( 'click', function () {
		var body = new FormData();
		body.append( 'action', wfwinitSettings.action );
		body.append( 'nonce', wfwinitSettings.nonce );

		button.disabled = true;
		result.textContent = wfwinitSettings.testing;
		result.style.color = '';

		fetch( wfwinitSettings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				result.textContent = json && json.data && json.data.message ? json.data.message : wfwinitSettings.failed;
				result.style.color = json && json.success ? '#007017' : '#b32d2e';
			} )
			.catch( function () {
				result.textContent = wfwinitSettings.failed;
				result.style.color = '#b32d2e';
			} )
			.finally( function () {
				button.disabled = false;
			} );
	} );
}() );
