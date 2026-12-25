( function ( pluginCheck ) {
	const checkItButton = document.getElementById( 'plugin-check__submit' );
	const resultsContainer = document.getElementById( 'plugin-check__results' );
	const exportContainer = document.getElementById(
		'plugin-check__export-controls'
	);
	const collapseExpandContainer = document.getElementById(
		'plugin-check__collapse-expand-controls'
	);
	const spinner = document.getElementById( 'plugin-check__spinner' );
	const clientError = document.getElementById( 'plugin-check__client-error' );
	const pluginsList = document.getElementById(
		'plugin-check__plugins-dropdown'
	);
	const categoriesList = document.querySelectorAll(
		'input[name=categories]'
	);
	const typesList = document.querySelectorAll( 'input[name=types]' );
	const templates = {};

	// Return early if the elements cannot be found on the page.
	if (
		! checkItButton ||
		! pluginsList ||
		! resultsContainer ||
		! exportContainer ||
		! collapseExpandContainer ||
		! spinner ||
		! clientError ||
		! categoriesList.length ||
		! typesList.length
	) {
		console.error( 'Missing form elements on page' );
		return;
	}

	let aggregatedResults = createEmptyAggregatedResults();
	let falsePositiveResults = createEmptyAggregatedResults();
	let checksCompleted = false;
	exportContainer.classList.add( 'is-hidden' );
	exportContainer.addEventListener( 'click', onExportContainerClick );
	collapseExpandContainer.classList.add( 'is-hidden' );

	const includeExperimental = document.getElementById(
		'plugin-check__include-experimental'
	);
	const useAi = document.getElementById( 'plugin-check__use-ai' );
	const usePcpignore = document.getElementById(
		'plugin-check__use-pcpignore'
	);

	// Handle disabling the Check it button when a plugin is not selected.
	function canRunChecks() {
		if ( '' === pluginsList.value ) {
			checkItButton.disabled = true;
		} else {
			checkItButton.disabled = false;
		}
	}

	/**
	 * Gets the values of checked inputs from a list.
	 *
	 * @since 2.1.0
	 *
	 * @param {NodeList} list Inputs to read from.
	 * @return {Array} Selected values.
	 */
	function getSelectedValues( list ) {
		const values = [];
		for ( let i = 0; i < list.length; i++ ) {
			if ( list[ i ].checked ) {
				values.push( list[ i ].value );
			}
		}
		return values;
	}

	/**
	 * Posts FormData to the plugin's AJAX endpoint.
	 *
	 * Wraps fetch with the standard options (ajaxurl, POST, same-origin
	 * credentials) and parses the JSON response, surfacing server errors
	 * via handleDataErrors. The wrapper automatically appends the shared
	 * `pluginCheck.nonce` to the request body, so callers do not need to.
	 *
	 * @since 2.1.0
	 *
	 * @param {FormData} formData Form data to send. Must include 'action'.
	 * @return {Promise<Object>} Resolves with the response data on success.
	 */
	function fetchAJAX( formData ) {
		const requestBody = new FormData();
		for ( const pair of formData.entries() ) {
			requestBody.append( pair[ 0 ], pair[ 1 ] );
		}
		requestBody.append( 'nonce', pluginCheck.nonce );

		return fetch( ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			body: requestBody,
		} )
			.then( ( response ) => response.json() )
			.then( handleDataErrors )
			.then( ( responseData ) => responseData.data );
	}

	// Run on page load to test if dropdown is auto populated.
	canRunChecks();
	pluginsList.addEventListener( 'change', canRunChecks );

	function saveUserSettings() {
		const selectedCategories = [];

		// Assuming you have a list of category checkboxes, find the selected ones.
		categoriesList.forEach( function ( checkbox ) {
			if ( checkbox.checked ) {
				selectedCategories.push( checkbox.value );
			}
		} );

		// Join the selected category slugs with '__' and save it as a user setting.
		const settingValue = selectedCategories.join( '__' );
		window.setUserSetting(
			'plugin_check_category_preferences',
			settingValue
		);
	}

	// Attach the saveUserSettings function when a category checkbox is clicked.
	categoriesList.forEach( function ( checkbox ) {
		checkbox.addEventListener( 'change', saveUserSettings );
	} );

	// When the Check it button is clicked.
	checkItButton.addEventListener( 'click', ( e ) => {
		e.preventDefault();

		resetResults();
		announce( defaultString( 'checkingPlugin' ) );
		checkItButton.disabled = true;
		pluginsList.disabled = true;
		spinner.classList.add( 'is-active' );
		clientError.innerText = '';
		clientError.classList.add( 'is-hidden' );

		for ( let i = 0; i < categoriesList.length; i++ ) {
			categoriesList[ i ].disabled = true;
		}
		for ( let i = 0; i < typesList.length; i++ ) {
			typesList[ i ].disabled = true;
		}
		if ( useAi ) {
			useAi.disabled = true;
		}
		if ( usePcpignore ) {
			usePcpignore.disabled = true;
		}
		if ( includeExperimental ) {
			includeExperimental.disabled = true;
		}

		const plugin = pluginsList.value;
		const categories = getSelectedValues( categoriesList );
		const types = getSelectedValues( typesList );
		const useAiChecked = useAi && useAi.checked ? 1 : 0;
		const usePcpignoreChecked =
			usePcpignore && usePcpignore.checked ? 1 : 0;
		const includeExperimentalChecked =
			includeExperimental && includeExperimental.checked ? 1 : 0;
		let currentChecks;

		getChecksToRun(
			plugin,
			categories,
			includeExperimentalChecked,
			useAiChecked,
			usePcpignoreChecked
		)
			.then( ( data ) => {
				currentChecks = data.checks;
				return setUpEnvironment(
					plugin,
					currentChecks,
					includeExperimentalChecked,
					useAiChecked,
					usePcpignoreChecked
				);
			} )
			.then( () =>
				runChecks(
					plugin,
					currentChecks,
					types,
					includeExperimentalChecked,
					useAiChecked,
					usePcpignoreChecked
				)
			)
			.then( () => cleanUpEnvironment() )
			.then( ( data ) => {
				console.log( data.message );
				resetForm();
			} )
			.catch( ( error ) => {
				clientError.innerText = error.message;
				clientError.classList.remove( 'is-hidden' );
				clientError.focus();

				console.error( error );
				const errorMsg =
					error && error.message ? error.message : String( error );
				announce( errorMsg );

				resetForm();
			} );
	} );

	/**
	 * Reset the results container.
	 *
	 * @since 1.0.0
	 */
	function resetResults() {
		// Empty the results container.
		resultsContainer.textContent = '';
		exportContainer.innerHTML = '';
		exportContainer.classList.add( 'is-hidden' );
		collapseExpandContainer.classList.add( 'is-hidden' );
		resetAggregatedResults();
		checksCompleted = false;
	}

	/**
	 * Resets the form controls once checks have completed or failed.
	 *
	 * @since 1.0.0
	 */
	function resetForm() {
		spinner.classList.remove( 'is-active' );
		checkItButton.disabled = false;
		pluginsList.disabled = false;
		for ( let i = 0; i < categoriesList.length; i++ ) {
			categoriesList[ i ].disabled = false;
		}
		for ( let i = 0; i < typesList.length; i++ ) {
			typesList[ i ].disabled = false;
		}
		if ( useAi ) {
			useAi.disabled = false;
		}
		if ( usePcpignore ) {
			usePcpignore.disabled = false;
		}
		if ( includeExperimental ) {
			includeExperimental.disabled = false;
		}
	}

	function createEmptyAggregatedResults() {
		return {
			errors: {},
			warnings: {},
		};
	}

	function resetAggregatedResults() {
		aggregatedResults = createEmptyAggregatedResults();
		falsePositiveResults = createEmptyAggregatedResults();
	}

	function mergeAggregatedResults( results ) {
		const splitResults = splitResultsByFalsePositive( results );

		if ( splitResults.actionable.errors ) {
			mergeResultTree(
				aggregatedResults.errors,
				splitResults.actionable.errors
			);
		}
		if ( splitResults.actionable.warnings ) {
			mergeResultTree(
				aggregatedResults.warnings,
				splitResults.actionable.warnings
			);
		}
		if ( splitResults.falsePositive.errors ) {
			mergeResultTree(
				falsePositiveResults.errors,
				splitResults.falsePositive.errors
			);
		}
		if ( splitResults.falsePositive.warnings ) {
			mergeResultTree(
				falsePositiveResults.warnings,
				splitResults.falsePositive.warnings
			);
		}
	}

	function hasOwn( object, key ) {
		return Object.prototype.hasOwnProperty.call( object, key );
	}

	function mergeResultTree( target, source ) {
		for ( const file of Object.keys( source ) ) {
			if ( ! hasOwn( target, file ) ) {
				target[ file ] = {};
			}

			const sourceFile = source[ file ];
			const targetFile = target[ file ];

			for ( const line of Object.keys( sourceFile ) ) {
				if ( ! hasOwn( targetFile, line ) ) {
					targetFile[ line ] = {};
				}

				const sourceLine = sourceFile[ line ];
				const targetLine = targetFile[ line ];

				for ( const column of Object.keys( sourceLine ) ) {
					if ( ! hasOwn( targetLine, column ) ) {
						targetLine[ column ] = [];
					}

					for ( const entry of sourceLine[ column ] ) {
						targetLine[ column ].push( cloneResultEntry( entry ) );
					}
				}
			}
		}
	}

	function splitResultsByFalsePositive( results ) {
		const splitResults = {
			actionable: createEmptyAggregatedResults(),
			falsePositive: createEmptyAggregatedResults(),
		};
		const aiAnalysis =
			results && results.ai_analysis ? results.ai_analysis : {};

		splitResultType(
			results && results.errors ? results.errors : {},
			splitResults.actionable.errors,
			splitResults.falsePositive.errors,
			aiAnalysis
		);
		splitResultType(
			results && results.warnings ? results.warnings : {},
			splitResults.actionable.warnings,
			splitResults.falsePositive.warnings,
			aiAnalysis
		);

		return splitResults;
	}

	function splitResultType( results, actionable, falsePositive, aiAnalysis ) {
		for ( const file of Object.keys( results ) ) {
			const lines = results[ file ] || {};

			for ( const line of Object.keys( lines ) ) {
				const columns = lines[ line ] || {};

				for ( const column of Object.keys( columns ) ) {
					for ( const entry of columns[ column ] || [] ) {
						const aiData = findAiAnalysisForIssue(
							file,
							line,
							column,
							entry.code,
							aiAnalysis
						);
						const target =
							aiData && aiData.is_false_positive
								? falsePositive
								: actionable;
						const targetEntry = cloneResultEntry( entry );

						if ( aiData ) {
							targetEntry.ai_analysis = aiData;
						}

						addResultEntry(
							target,
							file,
							line,
							column,
							targetEntry
						);
					}
				}
			}
		}
	}

	function addResultEntry( target, file, line, column, entry ) {
		if ( ! hasOwn( target, file ) ) {
			target[ file ] = {};
		}
		if ( ! hasOwn( target[ file ], line ) ) {
			target[ file ][ line ] = {};
		}
		if ( ! hasOwn( target[ file ][ line ], column ) ) {
			target[ file ][ line ][ column ] = [];
		}

		target[ file ][ line ][ column ].push( entry );
	}

	function findAiAnalysisForIssue( file, line, column, code, aiAnalysis ) {
		if ( ! aiAnalysis || typeof aiAnalysis !== 'object' ) {
			return null;
		}

		const analysisEntries = Object.values( aiAnalysis );
		return (
			analysisEntries.find( function ( analysis ) {
				if ( ! analysis || typeof analysis !== 'object' ) {
					return false;
				}

				return (
					String( analysis.file || '' ) === String( file || '' ) &&
					parseInt( analysis.line, 10 ) === parseInt( line, 10 ) &&
					parseInt( analysis.column, 10 ) ===
						parseInt( column, 10 ) &&
					String( analysis.code || '' ) === String( code || '' )
				);
			} ) || null
		);
	}

	function cloneResultEntry( entry ) {
		return { ...entry };
	}

	function hasAggregatedResults() {
		return (
			hasEntries( aggregatedResults.errors ) ||
			hasEntries( aggregatedResults.warnings ) ||
			hasEntries( falsePositiveResults.errors ) ||
			hasEntries( falsePositiveResults.warnings )
		);
	}

	function getExportResults() {
		const exportResults = createEmptyAggregatedResults();

		mergeResultTree( exportResults.errors, aggregatedResults.errors );
		mergeResultTree( exportResults.warnings, aggregatedResults.warnings );
		mergeResultTree( exportResults.errors, falsePositiveResults.errors );
		mergeResultTree(
			exportResults.warnings,
			falsePositiveResults.warnings
		);

		return exportResults;
	}

	function hasEntries( tree ) {
		for ( const file of Object.keys( tree ) ) {
			const lines = tree[ file ] || {};

			for ( const line of Object.keys( lines ) ) {
				const columns = lines[ line ] || {};

				for ( const column of Object.keys( columns ) ) {
					if ( ( columns[ column ] || [] ).length > 0 ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Counts the total number of errors and warnings in the aggregated results.
	 *
	 * @since 1.9.0
	 *
	 * @return {Object} Object with errorCount and warningCount properties.
	 */
	function countResults() {
		let errorCount = 0;
		let warningCount = 0;

		// Count errors.
		for ( const file of Object.keys( aggregatedResults.errors ) ) {
			const lines = aggregatedResults.errors[ file ] || {};

			for ( const line of Object.keys( lines ) ) {
				const columns = lines[ line ] || {};

				for ( const column of Object.keys( columns ) ) {
					errorCount += ( columns[ column ] || [] ).length;
				}
			}
		}

		// Count warnings.
		for ( const file of Object.keys( aggregatedResults.warnings ) ) {
			const lines = aggregatedResults.warnings[ file ] || {};

			for ( const line of Object.keys( lines ) ) {
				const columns = lines[ line ] || {};

				for ( const column of Object.keys( columns ) ) {
					warningCount += ( columns[ column ] || [] ).length;
				}
			}
		}

		return { errorCount, warningCount };
	}

	function defaultString( key ) {
		if (
			pluginCheck.strings &&
			Object.prototype.hasOwnProperty.call( pluginCheck.strings, key )
		) {
			return pluginCheck.strings[ key ];
		}
		// Return empty string if localized string is missing.
		return '';
	}

	/**
	 * Rounds a number and formats it with the thousands separator of the WordPress locale.
	 *
	 * @param {number} number Number to format.
	 * @return {string} Formatted number.
	 */
	function formatNumber( number ) {
		return String( Math.round( number ) ).replace(
			/\B(?=(\d{3})+(?!\d))/g,
			() => pluginCheck.thousandsSeparator
		);
	}

	function renderExportButtons() {
		exportContainer.innerHTML = '';
		if ( ! checksCompleted ) {
			exportContainer.classList.add( 'is-hidden' );
			collapseExpandContainer.classList.add( 'is-hidden' );
			return;
		}

		exportContainer.classList.remove( 'is-hidden' );
		collapseExpandContainer.classList.remove( 'is-hidden' );

		const exportButtonConfigs = [
			{
				format: 'csv',
				label: defaultString( 'exportCsv' ),
			},
			{
				format: 'json',
				label: defaultString( 'exportJson' ),
			},
			{
				format: 'ctrf',
				label: defaultString( 'exportCtrf' ),
			},
			{
				format: 'markdown',
				label: defaultString( 'exportMarkdown' ),
			},
		];

		exportButtonConfigs.forEach( ( item ) => {
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.classList.add(
				'button',
				'button-secondary',
				'plugin-check__export-button'
			);
			button.textContent = item.label;
			button.setAttribute( 'data-export-format', item.format );
			exportContainer.appendChild( button );
		} );
	}

	function announce( message ) {
		if ( window.wp && window.wp.a11y && window.wp.a11y.speak ) {
			window.wp.a11y.speak( message );
			return;
		}

		console.warn( message );
	}

	function onExportContainerClick( event ) {
		const button = event.target.closest( '[data-export-format]' );
		if ( ! button || button.disabled ) {
			return;
		}

		event.preventDefault();
		handleExport( button );
	}

	function handleExport( button ) {
		if ( ! hasAggregatedResults() ) {
			announce( defaultString( 'noResults' ) );
			return;
		}

		const format = button.getAttribute( 'data-export-format' );
		if ( ! format ) {
			return;
		}

		const originalText = button.textContent;
		button.disabled = true;
		button.textContent = defaultString( 'exporting' );

		requestExport( format )
			.then( ( payload ) => {
				downloadExport( payload );
			} )
			.catch( ( error ) => {
				console.error( error );
				const failureMessage = defaultString( 'exportError' );
				announce( failureMessage );
			} )
			.finally( () => {
				button.disabled = false;
				button.textContent = originalText;
			} );
	}

	function requestExport( format ) {
		const payload = new FormData();
		payload.append( 'action', pluginCheck.actionExportResults );
		payload.append( 'format', format );
		if ( pluginsList.value ) {
			payload.append( 'plugin', pluginsList.value );
		}
		payload.append( 'plugin_label', getSelectedPluginLabel() );
		payload.append( 'results', JSON.stringify( getExportResults() ) );

		return fetchAJAX( payload ).then( ( data ) => {
			if ( ! data || ! data.content || ! data.filename ) {
				throw new Error( 'Export payload is incomplete' );
			}
			return data;
		} );
	}

	function downloadExport( exportPayload ) {
		const blob = new Blob( [ exportPayload.content ], {
			type: exportPayload.mime_type || 'text/plain',
		} );
		const downloadLink = document.createElement( 'a' );
		downloadLink.href = window.URL.createObjectURL( blob );
		downloadLink.download = exportPayload.filename;
		document.body.appendChild( downloadLink );
		downloadLink.click();
		document.body.removeChild( downloadLink );
		window.URL.revokeObjectURL( downloadLink.href );
	}

	function getSelectedPluginLabel() {
		const selectedIndex = pluginsList.selectedIndex;
		if ( selectedIndex < 0 ) {
			return '';
		}
		return pluginsList.options[ selectedIndex ].text;
	}

	/**
	 * Setup the runtime environment if needed.
	 *
	 * @since 1.0.0
	 *
	 * @param {string} plugin                   Plugin basename to check.
	 * @param {Array}  checks                   Check slugs that will run.
	 * @param {number} includeExperimentalInput Whether to include experimental checks.
	 * @param {number} useAiInput               Whether to enable AI analysis.
	 * @param {number} usePcpignoreInput        Whether to apply .pcpignore exclusions.
	 * @return {Promise<Object>} Resolves with the response message.
	 */
	function setUpEnvironment(
		plugin,
		checks,
		includeExperimentalInput,
		useAiInput,
		usePcpignoreInput
	) {
		const pluginCheckData = new FormData();
		pluginCheckData.append( 'plugin', plugin );
		pluginCheckData.append(
			'action',
			pluginCheck.actionSetUpRuntimeEnvironment
		);
		pluginCheckData.append(
			'include-experimental',
			includeExperimentalInput
		);
		pluginCheckData.append( 'use-ai', useAiInput );
		pluginCheckData.append( 'use-pcpignore', usePcpignoreInput );

		for ( let i = 0; i < checks.length; i++ ) {
			pluginCheckData.append( 'checks[]', checks[ i ] );
		}

		return fetchAJAX( pluginCheckData ).then( ( data ) => {
			if ( ! data || ! data.message ) {
				throw new Error( 'Response contains no data.' );
			}

			console.log( data.message );

			return data;
		} );
	}

	/**
	 * Cleanup the runtime environment.
	 *
	 * @since 1.0.0
	 *
	 * @return {Promise<Object>} Resolves with the response message.
	 */
	function cleanUpEnvironment() {
		const pluginCheckData = new FormData();
		pluginCheckData.append(
			'action',
			pluginCheck.actionCleanUpRuntimeEnvironment
		);

		return fetchAJAX( pluginCheckData ).then( ( data ) => {
			if ( ! data || ! data.message ) {
				throw new Error( 'Response contains no data.' );
			}

			return data;
		} );
	}

	/**
	 * Get the Checks to run.
	 *
	 * @since 1.0.0
	 *
	 * @param {string} plugin                   Plugin basename to evaluate.
	 * @param {Array}  categories               Selected category slugs.
	 * @param {number} includeExperimentalInput Whether to include experimental checks.
	 * @param {number} useAiInput               Whether to enable AI analysis.
	 * @param {number} usePcpignoreInput        Whether to apply .pcpignore exclusions.
	 * @return {Promise<Object>} Resolves with the response containing plugin and checks.
	 */
	function getChecksToRun(
		plugin,
		categories,
		includeExperimentalInput,
		useAiInput,
		usePcpignoreInput
	) {
		const pluginCheckData = new FormData();
		pluginCheckData.append( 'plugin', plugin );
		pluginCheckData.append( 'action', pluginCheck.actionGetChecksToRun );
		pluginCheckData.append(
			'include-experimental',
			includeExperimentalInput
		);
		pluginCheckData.append( 'use-ai', useAiInput );
		pluginCheckData.append( 'use-pcpignore', usePcpignoreInput );

		for ( let i = 0; i < categories.length; i++ ) {
			pluginCheckData.append( 'categories[]', categories[ i ] );
		}

		return fetchAJAX( pluginCheckData ).then( ( data ) => {
			if ( ! data || ! data.checks ) {
				throw new Error( 'Checks are missing from the response.' );
			}

			return data;
		} );
	}

	/**
	 * Run Checks.
	 *
	 * @since 1.0.0
	 *
	 * @param {string} plugin                   Plugin basename to check.
	 * @param {Array}  checks                   Check slugs to run.
	 * @param {Array}  types                    Result types to include (error, warning).
	 * @param {number} includeExperimentalInput Whether to include experimental checks.
	 * @param {number} useAiInput               Whether to enable AI analysis.
	 * @param {number} usePcpignoreInput        Whether to apply .pcpignore exclusions.
	 */
	async function runChecks(
		plugin,
		checks,
		types,
		includeExperimentalInput,
		useAiInput,
		usePcpignoreInput
	) {
		let isSuccessMessage = true;
		let aiStats = null;
		for ( let i = 0; i < checks.length; i++ ) {
			try {
				const results = await runCheck(
					plugin,
					checks[ i ],
					types,
					includeExperimentalInput,
					useAiInput,
					usePcpignoreInput
				);
				const splitResults = splitResultsByFalsePositive( results );
				const errorsLength = countResultTree(
					splitResults.actionable.errors
				);
				const warningsLength = countResultTree(
					splitResults.actionable.warnings
				);
				if (
					isSuccessMessage &&
					( errorsLength > 0 || warningsLength > 0 )
				) {
					isSuccessMessage = false;
				}
				mergeAggregatedResults( results );
				renderResults( results );

				// Collect AI stats across checks.
				if ( results.ai_stats ) {
					if ( ! aiStats ) {
						aiStats = {
							tokens_spent: 0,
							input_tokens: 0,
							output_tokens: 0,
							false_positives: 0,
							issues_analyzed: 0,
							models_used: [],
							providers_used: [],
						};
					}
					aiStats.tokens_spent += results.ai_stats.tokens_spent || 0;
					aiStats.input_tokens += results.ai_stats.input_tokens || 0;
					aiStats.output_tokens +=
						results.ai_stats.output_tokens || 0;
					aiStats.false_positives +=
						results.ai_stats.false_positives || 0;
					aiStats.issues_analyzed +=
						results.ai_stats.issues_analyzed || 0;
					if ( results.ai_stats.model_used ) {
						aiStats.models_used.push( results.ai_stats.model_used );
					}
					if ( results.ai_stats.provider_used ) {
						aiStats.providers_used.push(
							results.ai_stats.provider_used
						);
					}
				}
			} catch {
				// Ignore for now.
			}
		}

		renderFalsePositiveResults();
		const resultsMessage = renderResultsMessage(
			isSuccessMessage,
			aiStats
		);

		// Announce the check results summary so screen-reader users know
		// whether errors or warnings were found, rather than only the
		// internal runtime cleanup status.
		if ( resultsMessage ) {
			announce( resultsMessage );
		}
	}

	/**
	 * Renders result message.
	 *
	 * @since 1.0.0
	 *
	 * @param {boolean} isSuccessMessage Whether the message is a success message.
	 * @param {Object}  aiStats          AI statistics.
	 * @return {string} The rendered results message.
	 */
	function renderResultsMessage( isSuccessMessage, aiStats ) {
		// Count errors and warnings to determine notice severity and compose the message.
		const { errorCount, warningCount } = isSuccessMessage
			? { errorCount: 0, warningCount: 0 }
			: countResults();

		// Derive notice type from actual counts: errors → error, warnings-only → warning, none → success.
		let messageType;
		if ( errorCount > 0 ) {
			messageType = 'error';
		} else if ( warningCount > 0 ) {
			messageType = 'warning';
		} else {
			messageType = 'success';
		}

		let messageText;

		if ( isSuccessMessage ) {
			messageText = pluginCheck.successMessage;
		} else {
			/**
			 * Substitutes printf-style placeholders in a translated string.
			 * Handles both simple (%d, %s) and positional (%1$d, %2$s) placeholders.
			 *
			 * @param {string}    template The translated format string.
			 * @param {...string} args     Replacement values.
			 * @return {string} Formatted string with placeholders replaced.
			 */
			function sprintfReplace( template, ...args ) {
				let i = 0;
				return template.replace(
					/%(\d+\$)?[ds]/g,
					function ( _match, pos ) {
						const index = pos ? parseInt( pos, 10 ) - 1 : i++;
						return args[ index ] !== undefined
							? args[ index ]
							: _match;
					}
				);
			}

			// Build the individual count parts with proper plural/singular forms.
			let errorPart = '';
			if ( errorCount > 0 ) {
				errorPart = sprintfReplace(
					errorCount === 1
						? pluginCheck.errorString
						: pluginCheck.errorsString,
					errorCount
				);
			}

			let warningPart = '';
			if ( warningCount > 0 ) {
				warningPart = sprintfReplace(
					warningCount === 1
						? pluginCheck.warningString
						: pluginCheck.warningsString,
					warningCount
				);
			}

			// Assemble the final sentence from fully translatable PHP-provided templates
			// so that word order and connector phrases can be adapted for all languages.
			if ( errorPart && warningPart ) {
				messageText = sprintfReplace(
					pluginCheck.summaryBothTemplate,
					errorPart,
					warningPart
				);
			} else if ( errorPart ) {
				messageText = sprintfReplace(
					pluginCheck.summarySingleTemplate,
					errorPart
				);
			} else if ( warningPart ) {
				messageText = sprintfReplace(
					pluginCheck.summarySingleTemplate,
					warningPart
				);
			} else {
				// Fallback to default message if somehow no errors/warnings.
				messageText = pluginCheck.errorMessage;
			}
		}

		if ( aiStats ) {
			const { __, _n, sprintf } = wp.i18n;
			const aiParts = [];
			const modelsUsed = [
				...new Set( aiStats.models_used.filter( Boolean ) ),
			];
			const providersUsed = [
				...new Set( aiStats.providers_used.filter( Boolean ) ),
			];

			if ( aiStats.false_positives > 0 ) {
				aiParts.push(
					sprintf(
						/* translators: %s: Number of possible false positives. */
						_n(
							'AI detected %s possible false positive.',
							'AI detected %s possible false positives.',
							aiStats.false_positives,
							'plugin-check'
						),
						formatNumber( aiStats.false_positives )
					)
				);
			}
			if ( aiStats.input_tokens > 0 ) {
				aiParts.push(
					sprintf(
						/* translators: %s: Number of input tokens. */
						__( 'Input tokens: %s.', 'plugin-check' ),
						formatNumber( aiStats.input_tokens )
					)
				);
			}
			if ( aiStats.output_tokens > 0 ) {
				aiParts.push(
					sprintf(
						/* translators: %s: Number of output tokens. */
						__( 'Output tokens: %s.', 'plugin-check' ),
						formatNumber( aiStats.output_tokens )
					)
				);
			}
			if ( aiStats.tokens_spent > 0 ) {
				aiParts.push(
					sprintf(
						/* translators: %s: Number of tokens spent. */
						__( 'Tokens spent: %s.', 'plugin-check' ),
						formatNumber( aiStats.tokens_spent )
					)
				);
			}
			if ( modelsUsed.length > 0 || providersUsed.length > 0 ) {
				let model;
				if ( modelsUsed.length > 0 && providersUsed.length > 0 ) {
					model =
						providersUsed.join( ', ' ) +
						' ' +
						modelsUsed.join( ', ' );
				} else if ( modelsUsed.length > 0 ) {
					model = modelsUsed.join( ', ' );
				} else {
					model = providersUsed.join( ', ' );
				}
				aiParts.push(
					sprintf(
						/* translators: %s: AI provider and model names. */
						__( 'Model: %s.', 'plugin-check' ),
						model
					)
				);
			}
			// Each part is a whole translated sentence with its own punctuation.
			if ( aiParts.length > 0 ) {
				messageText += ' ' + aiParts.join( ' ' );
			}
		}

		resultsContainer.innerHTML =
			renderTemplate( 'plugin-check-results-complete', {
				type: messageType,
				message: messageText,
			} ) + resultsContainer.innerHTML;

		checksCompleted = true;
		renderExportButtons();

		return messageText;
	}

	/**
	 * Run a single check.
	 *
	 * @since 1.0.0
	 *
	 * @param {string} plugin                   The plugin to check.
	 * @param {string} check                    The check to run.
	 * @param {Array}  types                    Result types to include (error, warning).
	 * @param {number} includeExperimentalInput Whether to include experimental checks.
	 * @param {number} useAiInput               Whether to enable AI analysis.
	 * @param {number} usePcpignoreInput        Whether to apply .pcpignore exclusions.
	 * @return {Promise<Object>} The check results.
	 */
	function runCheck(
		plugin,
		check,
		types,
		includeExperimentalInput,
		useAiInput,
		usePcpignoreInput
	) {
		const pluginCheckData = new FormData();
		pluginCheckData.append( 'plugin', plugin );
		pluginCheckData.append( 'checks[]', check );
		pluginCheckData.append( 'action', pluginCheck.actionRunChecks );
		pluginCheckData.append(
			'include-experimental',
			includeExperimentalInput
		);
		pluginCheckData.append( 'use-ai', useAiInput );
		pluginCheckData.append( 'use-pcpignore', usePcpignoreInput );

		for ( let i = 0; i < types.length; i++ ) {
			pluginCheckData.append( 'types[]', types[ i ] );
		}

		return fetchAJAX( pluginCheckData ).then( ( data ) => {
			if ( ! data || ! data.message ) {
				throw new Error( 'Response contains no data' );
			}

			// Debug: Log AI data if present.
			if ( data.ai_analysis ) {
				console.log( 'AI Analysis received:', data.ai_analysis );
			}
			if ( data.ai_stats ) {
				console.log( 'AI Stats received:', data.ai_stats );
			}

			return data;
		} );
	}

	/**
	 * Handles any errors in the data returned from the response.
	 *
	 * @since 1.0.0
	 *
	 * @param {Object} data The response data.
	 * @return {Object} The response data.
	 */
	function handleDataErrors( data ) {
		if ( ! data ) {
			throw new Error( 'Response contains no data' );
		}

		if ( ! data.success ) {
			// Error payloads come in two shapes: WP_Error responses are
			// arrays ( [{ code, message }, ...] ), everything else is
			// passed through as-is ( e.g. { message: ... } ).
			const firstError = Array.isArray( data.data )
				? data.data[ 0 ]
				: data.data;

			// If not successful and no message in the response.
			if ( ! firstError || ! firstError.message ) {
				throw new Error( 'Response contains no data' );
			}

			// If not successful and there is a message in the response.
			throw new Error( firstError.message );
		}

		return data;
	}

	/**
	 * Renders results for each check on the page.
	 *
	 * @since 1.0.0
	 *
	 * @param {Object} results The results object.
	 */
	function renderResults( results ) {
		const { ai_analysis: aiAnalysis } = results || {};
		const splitResults = splitResultsByFalsePositive( results );
		const errors = splitResults.actionable.errors;
		const warnings = splitResults.actionable.warnings;

		// Render errors and warnings for files.
		for ( const file in errors ) {
			if ( warnings[ file ] ) {
				renderFileResults(
					file,
					errors[ file ],
					warnings[ file ],
					aiAnalysis
				);
				delete warnings[ file ];
			} else {
				renderFileResults( file, errors[ file ], [], aiAnalysis );
			}
		}

		// Render remaining files with only warnings.
		for ( const file in warnings ) {
			renderFileResults( file, [], warnings[ file ], aiAnalysis );
		}
	}

	/**
	 * Renders the file results table.
	 *
	 * @since 1.0.0
	 *
	 * @param {string} file       The file name for the results.
	 * @param {Object} errors     The file errors.
	 * @param {Object} warnings   The file warnings.
	 * @param {Object} aiAnalysis AI analysis results.
	 */
	function renderFileResults( file, errors, warnings, aiAnalysis ) {
		if (
			! hasEntries( { [ file ]: errors } ) &&
			! hasEntries( { [ file ]: warnings } )
		) {
			return;
		}

		const index =
			Date.now().toString( 36 ) +
			Math.random().toString( 36 ).substr( 2 );

		// Check if any errors or warnings have links.
		const hasLinks =
			hasLinksInResults( errors ) || hasLinksInResults( warnings );

		const errorCount = countResultTree( { [ file ]: errors } );
		const warningCount = countResultTree( { [ file ]: warnings } );

		const errorLabel =
			errorCount > 0
				? ( errorCount === 1
						? pluginCheck.errorString
						: pluginCheck.errorsString
				  ).replace( '%d', errorCount )
				: '';
		const warningLabel =
			warningCount > 0
				? ( warningCount === 1
						? pluginCheck.warningString
						: pluginCheck.warningsString
				  ).replace( '%d', warningCount )
				: '';

		// Render the file table.
		resultsContainer.innerHTML += renderTemplate(
			'plugin-check-results-table',
			{
				file,
				index,
				hasLinks,
				errorCount,
				warningCount,
				errorLabel,
				warningLabel,
			}
		);
		const resultsTable = document.getElementById(
			'plugin-check__results-body-' + index
		);

		// Render results to the table.
		renderResultRows(
			'ERROR',
			errors,
			resultsTable,
			hasLinks,
			aiAnalysis,
			file
		);
		renderResultRows(
			'WARNING',
			warnings,
			resultsTable,
			hasLinks,
			aiAnalysis,
			file
		);
	}

	/**
	 * Renders the possible false positives at the end of the results.
	 *
	 * @since 2.0.0
	 */
	function renderFalsePositiveResults() {
		if (
			! hasEntries( falsePositiveResults.errors ) &&
			! hasEntries( falsePositiveResults.warnings )
		) {
			return;
		}

		const index =
			Date.now().toString( 36 ) +
			Math.random().toString( 36 ).substr( 2 );
		const falsePositiveCount =
			countResultTree( falsePositiveResults.errors ) +
			countResultTree( falsePositiveResults.warnings );

		resultsContainer.innerHTML += renderTemplate(
			'plugin-check-results-false-positives',
			{
				index,
				count: falsePositiveCount,
			}
		);

		const falsePositiveContainer = document.getElementById(
			'plugin-check__false-positive-results-' + index
		);

		if ( ! falsePositiveContainer ) {
			return;
		}

		renderResultCollection(
			falsePositiveResults.errors,
			falsePositiveResults.warnings,
			falsePositiveContainer
		);
	}

	/**
	 * Renders a result collection into a specific container.
	 *
	 * @since 2.0.0
	 *
	 * @param {Object} containerErrors   Error results.
	 * @param {Object} containerWarnings Warning results.
	 * @param {Object} container         Container element.
	 */
	function renderResultCollection(
		containerErrors,
		containerWarnings,
		container
	) {
		const errors = cloneResultTree( containerErrors );
		const warnings = cloneResultTree( containerWarnings );

		for ( const file in errors ) {
			if ( warnings[ file ] ) {
				renderFileResultsInContainer(
					file,
					errors[ file ],
					warnings[ file ],
					container
				);
				delete warnings[ file ];
			} else {
				renderFileResultsInContainer(
					file,
					errors[ file ],
					[],
					container
				);
			}
		}

		for ( const file in warnings ) {
			renderFileResultsInContainer(
				file,
				[],
				warnings[ file ],
				container
			);
		}
	}

	/**
	 * Renders one file's results into a specific container.
	 *
	 * @since 2.0.0
	 *
	 * @param {string} file      File name.
	 * @param {Object} errors    Error results.
	 * @param {Object} warnings  Warning results.
	 * @param {Object} container Container element.
	 */
	function renderFileResultsInContainer( file, errors, warnings, container ) {
		if (
			! hasEntries( { [ file ]: errors } ) &&
			! hasEntries( { [ file ]: warnings } )
		) {
			return;
		}

		const index =
			Date.now().toString( 36 ) +
			Math.random().toString( 36 ).substr( 2 );
		const hasLinks =
			hasLinksInResults( errors ) || hasLinksInResults( warnings );

		const errorCount = countResultTree( { [ file ]: errors } );
		const warningCount = countResultTree( { [ file ]: warnings } );

		const errorLabel =
			errorCount > 0
				? ( errorCount === 1
						? pluginCheck.errorString
						: pluginCheck.errorsString
				  ).replace( '%d', errorCount )
				: '';
		const warningLabel =
			warningCount > 0
				? ( warningCount === 1
						? pluginCheck.warningString
						: pluginCheck.warningsString
				  ).replace( '%d', warningCount )
				: '';

		container.innerHTML += renderTemplate( 'plugin-check-results-table', {
			file,
			index,
			hasLinks,
			errorCount,
			warningCount,
			errorLabel,
			warningLabel,
		} );

		const resultsTable = document.getElementById(
			'plugin-check__results-body-' + index
		);

		renderResultRows( 'ERROR', errors, resultsTable, hasLinks, {}, file );
		renderResultRows(
			'WARNING',
			warnings,
			resultsTable,
			hasLinks,
			{},
			file
		);
	}

	/**
	 * Clones a result tree.
	 *
	 * @since 2.0.0
	 *
	 * @param {Object} tree Result tree.
	 * @return {Object} Cloned result tree.
	 */
	function cloneResultTree( tree ) {
		const clone = {};
		mergeResultTree( clone, tree || {} );
		return clone;
	}

	/**
	 * Counts all results in a result tree.
	 *
	 * @since 2.0.0
	 *
	 * @param {Object} tree Result tree.
	 * @return {number} Result count.
	 */
	function countResultTree( tree ) {
		let count = 0;

		for ( const file of Object.keys( tree || {} ) ) {
			const lines = tree[ file ] || {};

			for ( const line of Object.keys( lines ) ) {
				const columns = lines[ line ] || {};

				for ( const column of Object.keys( columns ) ) {
					count += ( columns[ column ] || [] ).length;
				}
			}
		}

		return count;
	}

	/**
	 * Checks if there are any links in the results object.
	 *
	 * @since 1.0.0
	 *
	 * @param {Object} results The results object.
	 * @return {boolean} True if there are links, false otherwise.
	 */
	function hasLinksInResults( results ) {
		for ( const line in results ) {
			for ( const column in results[ line ] ) {
				for ( let i = 0; i < results[ line ][ column ].length; i++ ) {
					if ( results[ line ][ column ][ i ].link ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Renders a result row onto the file table.
	 *
	 * @since 1.0.0
	 *
	 * @param {string}  type       The result type. Either ERROR or WARNING.
	 * @param {Object}  results    The results object.
	 * @param {Object}  table      The HTML table to append a result row to.
	 * @param {boolean} hasLinks   Whether any result has links.
	 * @param {Object}  aiAnalysis AI analysis results.
	 * @param {string}  file       The file path.
	 */
	function renderResultRows(
		type,
		results,
		table,
		hasLinks,
		aiAnalysis,
		file
	) {
		// Loop over each result by the line, column and messages.
		for ( const line in results ) {
			for ( const column in results[ line ] ) {
				for ( let i = 0; i < results[ line ][ column ].length; i++ ) {
					const message = results[ line ][ column ][ i ].message;
					const docs = results[ line ][ column ][ i ].docs;
					const code = results[ line ][ column ][ i ].code;
					const link = results[ line ][ column ][ i ].link;
					const storedAiData =
						results[ line ][ column ][ i ].ai_analysis || null;

					// Find AI analysis for this issue.
					const aiData =
						storedAiData ||
						findAiAnalysisForIssue(
							file,
							line,
							column,
							code,
							aiAnalysis
						);

					const rowData = {
						line,
						column,
						type,
						message,
						docs,
						code,
						link,
						hasLinks,
					};

					// Add AI analysis data if available.
					if ( aiData ) {
						rowData.ai_analysis = aiData;
					}

					table.innerHTML += renderTemplate(
						'plugin-check-results-row',
						rowData
					);
				}
			}
		}
	}

	/**
	 * Renders the template with data.
	 *
	 * @since 1.0.0
	 *
	 * @param {string} templateSlug The template slug
	 * @param {Object} data         Template data.
	 * @return {string} Template HTML.
	 */
	function renderTemplate( templateSlug, data ) {
		if ( ! templates[ templateSlug ] ) {
			templates[ templateSlug ] = wp.template( templateSlug );
		}
		const template = templates[ templateSlug ];
		return template( data );
	}

	/**
	 * Toggles the open/collapsed state of a single file section.
	 *
	 * @since 2.1.0
	 *
	 * @param {HTMLElement} section The file section element.
	 */
	function toggleFileSection( section ) {
		if ( ! section ) {
			return;
		}
		const header = section.querySelector(
			'.plugin-check__file-section-header'
		);
		const isCollapsed = section.classList.contains(
			'plugin-check__file-section--collapsed'
		);
		if ( isCollapsed ) {
			section.classList.remove( 'plugin-check__file-section--collapsed' );
			if ( header ) {
				header.setAttribute( 'aria-expanded', 'true' );
			}
		} else {
			section.classList.add( 'plugin-check__file-section--collapsed' );
			if ( header ) {
				header.setAttribute( 'aria-expanded', 'false' );
			}
		}
	}

	/**
	 * Sets the open state of every file section in the results container.
	 *
	 * @since 2.1.0
	 *
	 * @param {boolean} open Open state to apply.
	 */
	function setAllFileSectionsOpen( open ) {
		const sections = resultsContainer.querySelectorAll(
			'.plugin-check__file-section'
		);
		sections.forEach( function ( section ) {
			const header = section.querySelector(
				'.plugin-check__file-section-header'
			);
			if ( open ) {
				section.classList.remove(
					'plugin-check__file-section--collapsed'
				);
				if ( header ) {
					header.setAttribute( 'aria-expanded', 'true' );
				}
			} else {
				section.classList.add(
					'plugin-check__file-section--collapsed'
				);
				if ( header ) {
					header.setAttribute( 'aria-expanded', 'false' );
				}
			}
		} );
	}

	// Delegated click handler for individual file section headers.
	resultsContainer.addEventListener( 'click', function ( event ) {
		const header = event.target.closest(
			'.plugin-check__file-section-header'
		);
		if ( ! header ) {
			return;
		}
		event.preventDefault();
		const section = header.closest( '.plugin-check__file-section' );
		toggleFileSection( section );
	} );

	// Wire up the Collapse All / Expand All buttons.
	const expandAllButton = document.getElementById(
		'plugin-check__expand-all'
	);
	const collapseAllButton = document.getElementById(
		'plugin-check__collapse-all'
	);

	if ( expandAllButton ) {
		expandAllButton.addEventListener( 'click', function () {
			setAllFileSectionsOpen( true );
		} );
	}

	if ( collapseAllButton ) {
		collapseAllButton.addEventListener( 'click', function () {
			setAllFileSectionsOpen( false );
		} );
	}
} )( PLUGIN_CHECK );
