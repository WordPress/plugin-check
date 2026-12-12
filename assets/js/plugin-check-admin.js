( function ( pluginCheck ) {
	const checkItButton = document.getElementById( 'plugin-check__submit' );
	const resultsContainer = document.getElementById( 'plugin-check__results' );
	const exportContainer = document.getElementById(
		'plugin-check__export-controls'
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
	const report = document.getElementById( 'plugin-check__report' );

	// Return early if the elements cannot be found on the page.
	if (
		! checkItButton ||
		! pluginsList ||
		! resultsContainer ||
		! report ||
		! exportContainer ||
		! spinner ||
		! clientError ||
		! categoriesList.length ||
		! typesList.length
	) {
		console.error( 'Missing form elements on page' );
		return;
	}

	const summary = document.getElementById( 'plugin-check__summary' );
	const summaryTitle = document.getElementById(
		'plugin-check__summary-title'
	);
	const summaryMeta = document.getElementById( 'plugin-check__summary-meta' );
	const falsePositivesContainer = document.getElementById(
		'plugin-check__false-positives-container'
	);
	const optionsDetails = document.getElementById( 'plugin-check__options' );
	const optionsSummary = document.getElementById(
		'plugin-check__options-summary'
	);
	const templates = {};
	const { __, _n, sprintf } = wp.i18n;

	let aggregatedResults = createEmptyAggregatedResults();
	let falsePositiveResults = createEmptyAggregatedResults();
	let checksCompleted = false;
	exportContainer.classList.add( 'is-hidden' );
	exportContainer.addEventListener( 'click', onExportContainerClick );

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
		if ( optionsDetails ) {
			optionsDetails.open = false;
		}
		lastRunCategories = getSelectedLabels( categoriesList );
		showRunningReport();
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

				// Do not leave an empty "Running plugin checks…" report below
				// the error. Keep it when the checks finished and only the
				// cleanup failed, since the results are still valid.
				if ( ! checksCompleted ) {
					report.classList.remove( 'is-running' );
					report.hidden = true;
				}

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
		falsePositivesContainer.textContent = '';
		exportContainer.innerHTML = '';
		exportContainer.classList.add( 'is-hidden' );
		resetAggregatedResults();
		resetReportState();
		checksCompleted = false;
		report.hidden = true;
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
			return;
		}

		exportContainer.classList.remove( 'is-hidden' );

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
				renderReport();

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

			// Count the check as finished whether or not it succeeded.
			setRunningProgress( i + 1, checks.length );
		}

		renderReport();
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

		renderSummary( messageType, messageText );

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

	/*
	 * Results report.
	 *
	 * Results arrive one check at a time and are merged into the aggregated
	 * trees. The report flattens those trees into a list of issues and
	 * renders it, filtered and grouped by the viewer's choices.
	 */

	// Number of issues shown per group before "Show more".
	const GROUP_PREVIEW_SIZE = 10;

	// Paths that are usually development-only and not shipped.
	const DEV_PATH_PATTERN =
		/(^|\/)\.[^/]+|^(tests?|bin|scripts|node_modules|releases)(\/|$)/;

	const reportState = {
		type: 'all',
		check: null,
		search: '',
		hideDev: false,
		groupBy: 'file',
		expanded: new Set(),
		showAll: new Set(),
		falsePositivesOpen: false,
	};
	let lastRunCategories = [];
	let runningProgress = '';

	const searchInput = document.getElementById( 'plugin-check__search' );
	const hideDevInput = document.getElementById( 'plugin-check__hide-dev' );
	const checksList = document.getElementById( 'plugin-check__checks' );
	const checksCount = document.getElementById( 'plugin-check__checks-count' );
	const activeFilter = document.getElementById(
		'plugin-check__active-filter'
	);
	const toggleAllButton = document.getElementById(
		'plugin-check__toggle-all'
	);

	/**
	 * Resets the viewer's filters for a new run.
	 *
	 * @since 2.3.0
	 */
	function resetReportState() {
		reportState.type = 'all';
		reportState.check = null;
		reportState.search = '';
		reportState.expanded.clear();
		reportState.showAll.clear();
		reportState.falsePositivesOpen = false;
		runningProgress = '';
		if ( searchInput ) {
			searchInput.value = '';
		}
	}

	/**
	 * Gets the labels of the checked inputs from a list.
	 *
	 * @since 2.3.0
	 *
	 * @param {NodeList|Array} list Inputs to read from.
	 * @return {Array} Labels of checked inputs.
	 */
	function getSelectedLabels( list ) {
		return Array.prototype.filter
			.call( list, ( input ) => input && input.checked )
			.map( ( input ) => {
				const label = input.closest( 'label' );
				return (
					input.dataset.label ||
					( label ? label.textContent.trim() : '' ) ||
					input.value
				);
			} );
	}

	/**
	 * Shows the options that are on as chips in the collapsed Options row.
	 *
	 * @since 2.3.0
	 */
	function renderOptionsSummary() {
		if ( ! optionsSummary ) {
			return;
		}

		const chips = ( labels ) =>
			labels
				.map(
					( label ) =>
						'<span class="plugin-check__chip">' +
						escapeHtml( label ) +
						'</span>'
				)
				.join( ' ' );
		const offChip = ( label ) =>
			'<span class="plugin-check__chip plugin-check__chip--off">' +
			escapeHtml( label ) +
			'</span>';

		// Experimental sits with the categories because it changes which checks run.
		const categoryLabels = getSelectedLabels( categoriesList ).concat(
			getSelectedLabels( [ includeExperimental ].filter( Boolean ) )
		);
		const aiLabels = getSelectedLabels( [ useAi ].filter( Boolean ) );
		const exclusionLabels = getSelectedLabels(
			[ usePcpignore ].filter( Boolean )
		);

		optionsSummary.innerHTML = [
			chips( categoryLabels ) ||
				offChip( __( 'No categories', 'plugin-check' ) ),
			chips( getSelectedLabels( typesList ) ) ||
				offChip( __( 'No types', 'plugin-check' ) ),
			[
				chips( aiLabels ),
				chips( exclusionLabels ) ||
					offChip( __( 'No exclusions', 'plugin-check' ) ),
			]
				.filter( Boolean )
				.join( ' ' ),
		].join( ' <span class="plugin-check__options-sep">|</span> ' );
	}

	/**
	 * Escapes a string for use in HTML.
	 *
	 * @since 2.3.0
	 *
	 * @param {string} value Value to escape.
	 * @return {string} Escaped value.
	 */
	function escapeHtml( value ) {
		return String( value ).replace(
			/[&<>"']/g,
			( c ) =>
				( {
					'&': '&amp;',
					'<': '&lt;',
					'>': '&gt;',
					'"': '&quot;',
					"'": '&#39;',
				} )[ c ]
		);
	}

	/**
	 * Returns the short name of a check code, e.g. "NonPrefixedFunctionFound".
	 *
	 * @since 2.3.0
	 *
	 * @param {string} code Check code.
	 * @return {string} Short name.
	 */
	function shortCode( code ) {
		return String( code || '' )
			.split( '.' )
			.pop();
	}

	/**
	 * Splits a path into its directory and base name.
	 *
	 * @since 2.3.0
	 *
	 * @param {string} path File path.
	 * @return {Object} Object with dir and base properties.
	 */
	function splitPath( path ) {
		const index = path.lastIndexOf( '/' );
		return index < 0
			? { dir: '', base: path }
			: {
					dir: path.slice( 0, index + 1 ),
					base: path.slice( index + 1 ),
				};
	}

	/**
	 * Splits a check code into its namespace and short name.
	 *
	 * @since 2.3.0
	 *
	 * @param {string} code Check code, e.g. "WordPress.WP.I18n.MissingTranslatorsComment".
	 * @return {Object} Object with dir and base properties.
	 */
	function splitCode( code ) {
		const index = code.lastIndexOf( '.' );
		return index < 0
			? { dir: '', base: code }
			: {
					dir: code.slice( 0, index + 1 ),
					base: code.slice( index + 1 ),
				};
	}

	/**
	 * Flattens a result tree into a list of issues.
	 *
	 * @since 2.3.0
	 *
	 * @param {Object}  tree          Result tree.
	 * @param {string}  type          ERROR or WARNING.
	 * @param {boolean} falsePositive Whether AI flagged these as false positives.
	 * @param {Array}   issues        List to push into.
	 */
	function flattenResultTree( tree, type, falsePositive, issues ) {
		for ( const file of Object.keys( tree || {} ) ) {
			const lines = tree[ file ] || {};

			for ( const line of Object.keys( lines ) ) {
				const columns = lines[ line ] || {};

				for ( const column of Object.keys( columns ) ) {
					for ( const entry of columns[ column ] || [] ) {
						issues.push( {
							file,
							line: parseInt( line, 10 ) || 0,
							column: parseInt( column, 10 ) || 0,
							type,
							code: entry.code || '',
							message: entry.message || '',
							docs: entry.docs || '',
							link: entry.link || '',
							ai_analysis: entry.ai_analysis || null,
							falsePositive,
							isDev: DEV_PATH_PATTERN.test( file ),
						} );
					}
				}
			}
		}
	}

	/**
	 * Gets all issues found so far.
	 *
	 * @since 2.3.0
	 *
	 * @return {Object} Object with actionable and falsePositive issue lists.
	 */
	function getIssues() {
		const actionable = [];
		const falsePositive = [];

		flattenResultTree(
			aggregatedResults.errors,
			'ERROR',
			false,
			actionable
		);
		flattenResultTree(
			aggregatedResults.warnings,
			'WARNING',
			false,
			actionable
		);
		flattenResultTree(
			falsePositiveResults.errors,
			'ERROR',
			true,
			falsePositive
		);
		flattenResultTree(
			falsePositiveResults.warnings,
			'WARNING',
			true,
			falsePositive
		);

		return { actionable, falsePositive };
	}

	/**
	 * Counts the issues of one type.
	 *
	 * @since 2.3.0
	 *
	 * @param {Array}  issues Issues.
	 * @param {string} type   ERROR or WARNING.
	 * @return {number} Count.
	 */
	function countType( issues, type ) {
		return issues.filter( ( issue ) => issue.type === type ).length;
	}

	/**
	 * Sort rank of a result type, errors first.
	 *
	 * @since 2.3.0
	 *
	 * @param {string} type ERROR or WARNING.
	 * @return {number} Rank.
	 */
	function typeRank( type ) {
		return 'ERROR' === type ? 0 : 1;
	}

	/**
	 * Applies the viewer's filters to a list of issues.
	 *
	 * @since 2.3.0
	 *
	 * @param {Array} issues Issues.
	 * @return {Array} Matching issues.
	 */
	function filterIssues( issues ) {
		const search = reportState.search.toLowerCase();

		return issues.filter(
			( issue ) =>
				( 'all' === reportState.type ||
					issue.type === reportState.type ) &&
				( ! reportState.check || issue.code === reportState.check ) &&
				( ! reportState.hideDev || ! issue.isDev ) &&
				( ! search ||
					( issue.file + ' ' + issue.code + ' ' + issue.message )
						.toLowerCase()
						.includes( search ) )
		);
	}

	/**
	 * Shows the report while checks are still running.
	 *
	 * @since 2.3.0
	 */
	function showRunningReport() {
		report.hidden = false;
		report.classList.add( 'is-running' );
		summary.classList.remove( 'is-error', 'is-warning' );
		summaryTitle.textContent = defaultString( 'checkingPlugin' );
		summaryMeta.textContent = '';
		renderReport();
	}

	/**
	 * Updates the running progress line.
	 *
	 * @since 2.3.0
	 *
	 * @param {number} done  Checks finished.
	 * @param {number} total Checks to run.
	 */
	function setRunningProgress( done, total ) {
		runningProgress = sprintf(
			/* translators: 1: Number of checks finished, 2: Number of checks to run. */
			__( '%1$s of %2$s checks finished', 'plugin-check' ),
			formatNumber( done ),
			formatNumber( total )
		);
		summaryMeta.textContent = runningProgress;
	}

	/**
	 * Renders the summary once all checks have run.
	 *
	 * @since 2.3.0
	 *
	 * @param {string} messageType error, warning or success.
	 * @param {string} messageText Summary sentence.
	 */
	function renderSummary( messageType, messageText ) {
		const { actionable } = getIssues();
		const files = new Set( actionable.map( ( issue ) => issue.file ) );
		const parts = [ __( 'Checks complete', 'plugin-check' ) ];

		if ( actionable.length ) {
			parts.push(
				sprintf(
					/* translators: 1: Number of issues, e.g. "5 issues". 2: Number of files, e.g. "2 files". */
					__( '%1$s in %2$s', 'plugin-check' ),
					sprintf(
						/* translators: %s: Number of issues. */
						_n(
							'%s issue',
							'%s issues',
							actionable.length,
							'plugin-check'
						),
						formatNumber( actionable.length )
					),
					sprintf(
						/* translators: %s: Number of files. */
						_n( '%s file', '%s files', files.size, 'plugin-check' ),
						formatNumber( files.size )
					)
				)
			);
		}
		if ( lastRunCategories.length ) {
			parts.push( lastRunCategories.join( ', ' ) );
		}

		report.hidden = false;
		report.classList.remove( 'is-running' );
		summary.classList.remove( 'is-error', 'is-warning' );
		if ( 'error' === messageType || 'warning' === messageType ) {
			summary.classList.add( 'is-' + messageType );
		}
		summaryTitle.textContent = messageText;
		summaryMeta.textContent = parts.join( ' · ' );
	}

	/**
	 * Renders the counts, the checks list, the filters and the groups.
	 *
	 * @since 2.3.0
	 */
	function renderReport() {
		const { actionable, falsePositive } = getIssues();

		renderCounts( actionable );
		renderChecksList( actionable );
		checkCombo.setChecks( actionable );
		renderGroups(
			filterIssues( actionable ),
			resultsContainer,
			actionable.length
		);
		renderFalsePositives( falsePositive );
	}

	/**
	 * Renders the totals in the tiles and the type filter.
	 *
	 * @since 2.3.0
	 *
	 * @param {Array} issues Actionable issues.
	 */
	function renderCounts( issues ) {
		const counts = {
			all: issues.length,
			ERROR: countType( issues, 'ERROR' ),
			WARNING: countType( issues, 'WARNING' ),
			files: new Set( issues.map( ( issue ) => issue.file ) ).size,
		};

		report.querySelectorAll( '[data-count]' ).forEach( ( el ) => {
			el.textContent = formatNumber( counts[ el.dataset.count ] || 0 );
		} );
		report.querySelectorAll( '[data-filter-type]' ).forEach( ( el ) => {
			el.setAttribute(
				'aria-pressed',
				String( el.dataset.filterType === reportState.type )
			);
		} );
		hideDevInput.checked = reportState.hideDev;
	}

	/**
	 * Groups issues by check code, errors first, then by count.
	 *
	 * @since 2.3.0
	 *
	 * @param {Array} issues Issues.
	 * @return {Array} List of { code, count, type } objects.
	 */
	function summarizeChecks( issues ) {
		const byCode = new Map();

		issues.forEach( ( issue ) => {
			const entry = byCode.get( issue.code ) || {
				code: issue.code,
				count: 0,
				type: 'WARNING',
			};
			entry.count++;
			if ( 'ERROR' === issue.type ) {
				entry.type = 'ERROR';
			}
			byCode.set( issue.code, entry );
		} );

		return Array.from( byCode.values() ).sort(
			( a, b ) =>
				typeRank( a.type ) - typeRank( b.type ) || b.count - a.count
		);
	}

	/**
	 * Renders the list of checks that reported issues in the sidebar.
	 *
	 * @since 2.3.0
	 *
	 * @param {Array} issues Actionable issues.
	 */
	function renderChecksList( issues ) {
		const checks = summarizeChecks( issues );
		const max = Math.max( 1, ...checks.map( ( check ) => check.count ) );

		checksCount.textContent = sprintf(
			/* translators: %s: Number of checks that reported issues. */
			_n(
				'%s check with issues',
				'%s checks with issues',
				checks.length,
				'plugin-check'
			),
			formatNumber( checks.length )
		);

		checksList.innerHTML = checks
			.map( ( check ) => {
				const type = check.type.toLowerCase();
				return (
					'<li><button type="button" class="plugin-check__check" data-filter-check="' +
					escapeHtml( check.code ) +
					'" aria-pressed="' +
					String( reportState.check === check.code ) +
					'" title="' +
					escapeHtml( check.code ) +
					'"><span class="plugin-check__check-row"><span class="plugin-check__check-name"><span class="plugin-check__dot plugin-check__dot--' +
					type +
					'" aria-hidden="true"></span>' +
					escapeHtml( shortCode( check.code ) ) +
					'</span><span class="plugin-check__count">' +
					formatNumber( check.count ) +
					'</span></span><span class="plugin-check__bar plugin-check__bar--' +
					type +
					'" aria-hidden="true"><span style="width:' +
					Math.max( 4, ( check.count / max ) * 100 ) +
					'%"></span></span></button></li>'
				);
			} )
			.join( '' );
	}

	/**
	 * Renders issues as collapsible groups into a container.
	 *
	 * @since 2.3.0
	 *
	 * @param {Array}   issues          Issues to show.
	 * @param {Element} container       Container element.
	 * @param {number}  total           Number of issues before filtering.
	 * @param {boolean} isFalsePositive Whether these are false positives.
	 */
	function renderGroups( issues, container, total, isFalsePositive ) {
		if ( ! isFalsePositive ) {
			renderActiveFilter( issues.length, total );
		}

		container.textContent = '';

		if ( ! issues.length ) {
			if ( total > 0 ) {
				const empty = document.createElement( 'p' );
				empty.className = 'plugin-check__empty';
				empty.textContent = __(
					'No issues match these filters.',
					'plugin-check'
				);
				container.appendChild( empty );
			}
			return;
		}

		const byCheck = 'check' === reportState.groupBy && ! isFalsePositive;
		const groups = new Map();

		issues.forEach( ( issue ) => {
			const key = byCheck ? issue.code : issue.file;
			if ( ! groups.has( key ) ) {
				groups.set( key, [] );
			}
			groups.get( key ).push( issue );
		} );

		// Count errors once per group rather than in the sort comparator.
		const sorted = Array.from( groups.entries() )
			.map( ( [ key, items ] ) => ( {
				key,
				items,
				errors: countType( items, 'ERROR' ),
			} ) )
			.sort(
				( a, b ) =>
					b.errors - a.errors || b.items.length - a.items.length
			);
		const html = [];

		sorted.forEach( ( { key, items, errors } ) => {
			const warnings = items.length - errors;
			const groupKey = ( isFalsePositive ? 'fp:' : '' ) + key;
			const showAll = reportState.showAll.has( groupKey );

			// Errors first, then by position, so the preview is stable.
			items.sort(
				( a, b ) =>
					typeRank( a.type ) - typeRank( b.type ) ||
					a.line - b.line ||
					a.column - b.column
			);

			const shown = showAll
				? items
				: items.slice( 0, GROUP_PREVIEW_SIZE );
			const path = byCheck ? splitCode( key ) : splitPath( key );

			html.push(
				renderTemplate( 'plugin-check-results-group', {
					key: groupKey,
					dir: path.dir,
					base: path.base,
					open:
						reportState.expanded.has( groupKey ) ||
						sorted.length <= 3,
					isDev: ! byCheck && DEV_PATH_PATTERN.test( key ),
					errorLabel: errors
						? sprintf(
								/* translators: %s: Number of errors. */
								_n(
									'%s error',
									'%s errors',
									errors,
									'plugin-check'
								),
								formatNumber( errors )
							)
						: '',
					warningLabel: warnings
						? sprintf(
								/* translators: %s: Number of warnings. */
								_n(
									'%s warning',
									'%s warnings',
									warnings,
									'plugin-check'
								),
								formatNumber( warnings )
							)
						: '',
					moreLabel:
						items.length > shown.length
							? sprintf(
									/* translators: %s: Number of hidden issues. */
									_n(
										'Show %s more',
										'Show %s more',
										items.length - shown.length,
										'plugin-check'
									),
									formatNumber( items.length - shown.length )
								)
							: '',
					// Each row is rendered by its own template, which escapes it.
					rows: shown
						.map( ( issue ) => renderIssue( issue, byCheck ) )
						.join( '' ),
				} )
			);
		} );

		container.innerHTML = html.join( '' );
	}

	/**
	 * Renders one issue row.
	 *
	 * @since 2.3.0
	 *
	 * @param {Object}  issue   Issue.
	 * @param {boolean} byCheck Whether rows are grouped by check.
	 * @return {string} Row HTML.
	 */
	function renderIssue( issue, byCheck ) {
		const path = splitPath( issue.file );

		return renderTemplate( 'plugin-check-results-row', {
			type: issue.type,
			typeLabel:
				'ERROR' === issue.type
					? __( 'Error', 'plugin-check' )
					: __( 'Warning', 'plugin-check' ),
			line: issue.line,
			column: issue.column,
			message: issue.message,
			docs: issue.docs,
			code: issue.code,
			link: issue.link,
			ai_analysis: issue.ai_analysis,
			showFile: byCheck,
			showCode: ! byCheck,
			dir: path.dir,
			base: path.base,
		} );
	}

	/**
	 * Renders the "Showing X of Y" line for active filters.
	 *
	 * @since 2.3.0
	 *
	 * @param {number} shown Issues shown.
	 * @param {number} total Issues before filtering.
	 */
	function renderActiveFilter( shown, total ) {
		const parts = [];

		if ( reportState.check ) {
			parts.push(
				sprintf(
					/* translators: %s: Check code. */
					__( 'check %s', 'plugin-check' ),
					'<code>' + escapeHtml( reportState.check ) + '</code>'
				)
			);
		}
		if ( 'ERROR' === reportState.type ) {
			parts.push( escapeHtml( __( 'errors only', 'plugin-check' ) ) );
		} else if ( 'WARNING' === reportState.type ) {
			parts.push( escapeHtml( __( 'warnings only', 'plugin-check' ) ) );
		}
		if ( reportState.hideDev ) {
			parts.push(
				escapeHtml( __( 'development files hidden', 'plugin-check' ) )
			);
		}
		if ( reportState.search ) {
			parts.push(
				escapeHtml(
					sprintf(
						/* translators: %s: Search text. */
						__( 'matching "%s"', 'plugin-check' ),
						reportState.search
					)
				)
			);
		}

		activeFilter.hidden = ! parts.length;
		if ( ! parts.length ) {
			activeFilter.innerHTML = '';
			return;
		}

		activeFilter.innerHTML =
			escapeHtml(
				sprintf(
					/* translators: 1: Number of issues shown, 2: Total number of issues. */
					__( 'Showing %1$s of %2$s:', 'plugin-check' ),
					formatNumber( shown ),
					formatNumber( total )
				)
			) +
			' ' +
			parts.join( ', ' ) +
			' <button type="button" class="plugin-check__link-button" data-clear-filters="1">' +
			escapeHtml( __( 'Clear filters', 'plugin-check' ) ) +
			'</button>';
	}

	/**
	 * Renders the AI possible false positives below the report.
	 *
	 * @since 2.0.0
	 *
	 * @param {Array} issues False positive issues.
	 */
	function renderFalsePositives( issues ) {
		falsePositivesContainer.textContent = '';
		if ( ! issues.length ) {
			return;
		}

		const index = 'fp';
		falsePositivesContainer.innerHTML = renderTemplate(
			'plugin-check-results-false-positives',
			{
				index,
				count: formatNumber( issues.length ),
				open: reportState.falsePositivesOpen,
			}
		);

		const container = document.getElementById(
			'plugin-check__false-positive-results-' + index
		);
		if ( container ) {
			renderGroups( issues, container, issues.length, true );
		}
	}

	/**
	 * Re-renders only the groups after a filter change.
	 *
	 * @since 2.3.0
	 */
	function renderFilteredGroups() {
		const { actionable } = getIssues();
		renderCounts( actionable );
		renderChecksList( actionable );
		checkCombo.sync();
		const filtered = filterIssues( actionable );
		renderGroups( filtered, resultsContainer, actionable.length );
		announceFilterResult( filtered.length, actionable.length );
	}

	let filterAnnouncementTimer = null;

	/**
	 * Tells screen reader users what a filter change did.
	 *
	 * Waits until the viewer stops changing filters, so typing in the
	 * search box announces once rather than on every keystroke.
	 *
	 * @since 2.3.0
	 *
	 * @param {number} shown Issues shown.
	 * @param {number} total Issues before filtering.
	 */
	function announceFilterResult( shown, total ) {
		window.clearTimeout( filterAnnouncementTimer );
		filterAnnouncementTimer = window.setTimeout( () => {
			announce(
				shown === total
					? sprintf(
							/* translators: %s: Number of issues. */
							_n(
								'Showing %s issue.',
								'Showing all %s issues.',
								total,
								'plugin-check'
							),
							formatNumber( total )
						)
					: sprintf(
							/* translators: 1: Number of issues shown, 2: Total number of issues. */
							__(
								'Showing %1$s of %2$s issues.',
								'plugin-check'
							),
							formatNumber( shown ),
							formatNumber( total )
						)
			);
		}, 500 );
	}

	/**
	 * Moves keyboard focus to an element after a re-render, if it exists.
	 *
	 * @since 2.3.0
	 *
	 * @param {?Element} element Element to focus.
	 */
	function focusElement( element ) {
		if ( element ) {
			element.focus();
		}
	}

	report.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( 'button' );
		if ( ! button || ! report.contains( button ) ) {
			return;
		}

		if ( button.dataset.filterType ) {
			reportState.type =
				reportState.type === button.dataset.filterType
					? 'all'
					: button.dataset.filterType;
			renderFilteredGroups();
		} else if ( button.dataset.filterCheck ) {
			const code = button.dataset.filterCheck;
			reportState.check = reportState.check === code ? null : code;
			renderFilteredGroups();
			// The sidebar was rebuilt, so put focus back on the same check.
			focusElement(
				checksList.querySelector(
					'[data-filter-check="' + window.CSS.escape( code ) + '"]'
				)
			);
		} else if ( button.dataset.showMore ) {
			const groupKey = button.dataset.showMore;
			reportState.showAll.add( groupKey );
			reportState.expanded.add( groupKey );
			renderReport();
			// The button is gone once every issue shows, so focus its group.
			focusElement(
				report.querySelector(
					'.plugin-check__group[data-key="' +
						window.CSS.escape( groupKey ) +
						'"] > summary'
				)
			);
		} else if ( button.dataset.groupBy ) {
			reportState.groupBy = button.dataset.groupBy;
			reportState.expanded.clear();
			reportState.showAll.clear();
			report
				.querySelectorAll( '[data-group-by]' )
				.forEach( ( el ) =>
					el.setAttribute( 'aria-pressed', String( el === button ) )
				);
			renderFilteredGroups();
		} else if ( button.dataset.clearFilters ) {
			reportState.type = 'all';
			reportState.check = null;
			reportState.search = '';
			reportState.hideDev = false;
			searchInput.value = '';
			renderFilteredGroups();
			// The "Clear filters" button is gone, so focus the search box.
			focusElement( searchInput );
		} else if ( button.dataset.copy ) {
			copyCode( button.dataset.copy );
		} else if ( button === toggleAllButton ) {
			const groups = Array.from(
				resultsContainer.querySelectorAll( '.plugin-check__group' )
			);
			const openAll = groups.some( ( group ) => ! group.open );
			groups.forEach( ( group ) => {
				group.open = openAll;
			} );
			toggleAllButton.textContent = openAll
				? __( 'Collapse all', 'plugin-check' )
				: __( 'Expand all', 'plugin-check' );
		}
	} );

	// Remember which groups are open across re-renders.
	report.addEventListener(
		'toggle',
		( event ) => {
			const group = event.target;
			if ( ! group.classList ) {
				return;
			}
			if ( group.classList.contains( 'plugin-check__false-positives' ) ) {
				reportState.falsePositivesOpen = group.open;
				return;
			}
			if ( ! group.classList.contains( 'plugin-check__group' ) ) {
				return;
			}
			if ( group.open ) {
				reportState.expanded.add( group.dataset.key );
			} else {
				reportState.expanded.delete( group.dataset.key );
			}
		},
		true
	);

	// Wait for a pause in typing so large reports do not re-render per key.
	let searchTimer = null;
	searchInput.addEventListener( 'input', () => {
		window.clearTimeout( searchTimer );
		searchTimer = window.setTimeout( () => {
			reportState.search = searchInput.value.trim();
			renderFilteredGroups();
		}, 150 );
	} );

	hideDevInput.addEventListener( 'change', () => {
		reportState.hideDev = hideDevInput.checked;
		renderFilteredGroups();
	} );

	/**
	 * Copies a check code to the clipboard.
	 *
	 * @since 2.3.0
	 *
	 * @param {string} code Check code.
	 */
	function copyCode( code ) {
		if ( ! window.navigator.clipboard ) {
			return;
		}
		window.navigator.clipboard.writeText( code ).then(
			() =>
				announce(
					sprintf(
						/* translators: %s: Check code. */
						__( 'Copied %s', 'plugin-check' ),
						code
					)
				),
			() => {}
		);
	}

	/**
	 * Searchable check picker (ARIA combobox).
	 *
	 * @since 2.3.0
	 */
	const checkCombo = ( () => {
		const input = document.getElementById( 'plugin-check__check-input' );
		const list = document.getElementById( 'plugin-check__check-list' );
		const clear = document.getElementById( 'plugin-check__combo-clear' );
		const toggle = document.getElementById( 'plugin-check__combo-toggle' );
		let checks = [];
		let total = 0;
		let options = [];
		let active = -1;

		function highlight( text, query ) {
			const index = query ? text.toLowerCase().indexOf( query ) : -1;
			if ( index < 0 ) {
				return escapeHtml( text );
			}
			return (
				escapeHtml( text.slice( 0, index ) ) +
				'<mark>' +
				escapeHtml( text.slice( index, index + query.length ) ) +
				'</mark>' +
				escapeHtml( text.slice( index + query.length ) )
			);
		}

		function draw() {
			const raw = input.value.trim();
			// Show everything while the box only displays the current choice.
			const query =
				reportState.check && raw === shortCode( reportState.check )
					? ''
					: raw.toLowerCase();

			options = checks.filter(
				( check ) =>
					! query || check.code.toLowerCase().includes( query )
			);
			if ( ! query ) {
				options.unshift( { code: null, count: total } );
			}

			if ( ! options.length ) {
				list.innerHTML =
					'<li class="plugin-check__combo-empty">' +
					escapeHtml(
						sprintf(
							/* translators: %s: Search text. */
							__( 'No checks match "%s"', 'plugin-check' ),
							raw
						)
					) +
					'</li>';
				setActive( -1 );
				return;
			}

			list.innerHTML = options
				.map( ( option, i ) => {
					const selected =
						option.code === reportState.check ||
						( ! option.code && ! reportState.check );
					const name = option.code
						? highlight( shortCode( option.code ), query ) +
							( option.code !== shortCode( option.code )
								? '<span class="plugin-check__combo-sub">' +
									highlight( option.code, query ) +
									'</span>'
								: '' )
						: escapeHtml( __( 'All checks', 'plugin-check' ) );
					const dot = option.code
						? '<span class="plugin-check__dot plugin-check__dot--' +
							option.type.toLowerCase() +
							'" aria-hidden="true"></span>'
						: '<span></span>';

					return (
						'<li id="plugin-check__check-option-' +
						i +
						'" class="plugin-check__combo-option" role="option" data-index="' +
						i +
						'" aria-selected="' +
						String( selected ) +
						'">' +
						dot +
						'<span class="plugin-check__combo-name">' +
						name +
						'</span><span class="plugin-check__count">' +
						formatNumber( option.count ) +
						'</span></li>'
					);
				} )
				.join( '' );

			setActive(
				Math.max(
					0,
					options.findIndex(
						( option ) => option.code === reportState.check
					)
				)
			);
		}

		function setActive( index ) {
			active = options.length
				? ( index + options.length ) % options.length
				: -1;
			list.querySelectorAll( '.plugin-check__combo-option' ).forEach(
				( item, i ) =>
					item.classList.toggle( 'is-active', i === active )
			);
			const item = list.querySelector( '.is-active' );
			input.setAttribute( 'aria-activedescendant', item ? item.id : '' );
			if ( item ) {
				item.scrollIntoView( { block: 'nearest' } );
			}
		}

		function open() {
			if ( ! list.hidden ) {
				return;
			}
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			draw();
		}

		function close() {
			list.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			sync();
		}

		function choose( index ) {
			const option = options[ index ];
			if ( ! option ) {
				return;
			}
			reportState.check = option.code;
			close();
			renderFilteredGroups();
		}

		function sync() {
			if ( input.ownerDocument.activeElement !== input || list.hidden ) {
				input.value = reportState.check
					? shortCode( reportState.check )
					: '';
			}
			clear.hidden = ! reportState.check;
		}

		function setChecks( issues ) {
			checks = summarizeChecks( issues ).sort( ( a, b ) =>
				shortCode( a.code ).localeCompare( shortCode( b.code ) )
			);
			total = issues.length;
			if ( ! list.hidden ) {
				draw();
			}
			sync();
		}

		input.addEventListener( 'focus', () => {
			input.select();
			open();
		} );
		input.addEventListener( 'click', open );
		input.addEventListener( 'input', () => {
			if ( list.hidden ) {
				open();
			} else {
				draw();
			}
		} );
		input.addEventListener( 'keydown', ( event ) => {
			if ( 'ArrowDown' === event.key ) {
				event.preventDefault();
				if ( list.hidden ) {
					open();
				} else {
					setActive( active + 1 );
				}
			} else if ( 'ArrowUp' === event.key ) {
				event.preventDefault();
				if ( list.hidden ) {
					open();
				} else {
					setActive( active - 1 );
				}
			} else if ( 'Enter' === event.key ) {
				event.preventDefault();
				if ( ! list.hidden ) {
					choose( active );
				}
			} else if ( 'Escape' === event.key && ! list.hidden ) {
				event.preventDefault();
				close();
			} else if ( 'Tab' === event.key ) {
				close();
			}
		} );
		input.addEventListener( 'blur', () => {
			setTimeout( () => {
				if ( input.ownerDocument.activeElement !== input ) {
					close();
				}
			}, 0 );
		} );
		// Keep focus in the input while picking with the mouse.
		list.addEventListener( 'mousedown', ( event ) =>
			event.preventDefault()
		);
		list.addEventListener( 'click', ( event ) => {
			const item = event.target.closest( '.plugin-check__combo-option' );
			if ( item ) {
				choose( parseInt( item.dataset.index, 10 ) );
			}
		} );
		list.addEventListener( 'mousemove', ( event ) => {
			const item = event.target.closest( '.plugin-check__combo-option' );
			if ( item && parseInt( item.dataset.index, 10 ) !== active ) {
				setActive( parseInt( item.dataset.index, 10 ) );
			}
		} );
		clear.addEventListener( 'click', ( event ) => {
			event.stopPropagation();
			reportState.check = null;
			renderFilteredGroups();
			input.focus();
		} );
		toggle.addEventListener( 'mousedown', ( event ) => {
			event.preventDefault();
			if ( list.hidden ) {
				input.focus();
				open();
			} else {
				close();
			}
		} );

		return { setChecks, sync };
	} )();

	if ( optionsDetails ) {
		optionsDetails.addEventListener( 'change', renderOptionsSummary );
		pluginsList.addEventListener( 'change', renderOptionsSummary );
		renderOptionsSummary();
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
} )( PLUGIN_CHECK );
