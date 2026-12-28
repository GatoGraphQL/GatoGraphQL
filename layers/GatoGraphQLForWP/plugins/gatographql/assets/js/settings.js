/**
 * Settings page.
 *
 * Every setting is printed by PHP, from its definition in its
 * ModuleResolver. This script knows no setting: it enhances
 * the HTML that was printed, which also works without it.
 */
( function () {
	'use strict';

	const l10n = window.gatoSettingsL10n || {};
	const format = ( text, ...values ) => {
		let index = 0;
		return String( text || '' )
			.replace( /%(\d+)\$s/g, ( match, position ) => String( values[ Number( position ) - 1 ] ) )
			.replace( /%s/g, () => String( values[ index++ ] ) );
	};
	const OWN_FIELD_NAMES = [ 'option_page', 'action', '_wpnonce', '_wp_http_referer', 'form-origin' ];

	/**
	 * Legacy: the links that show the settings hidden via CSS_STYLE
	 */
	function initShowSettingsItems( page ) {
		page.querySelectorAll( '.gatographql-settings-section a.gatographql-show-settings-items' ).forEach( ( link ) => {
			link.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				link.closest( '.gatographql-settings-section' ).querySelectorAll( '.gatographql-settings-item' ).forEach( ( item ) => {
					item.style.display = '';
				} );
			} );
		} );
	}

	/**
	 * The values of a field, as they would be submitted
	 */
	function getFieldValues( form, name ) {
		const values = [];
		Array.from( form.elements ).forEach( ( element ) => {
			if ( element.name !== name || element.disabled ) {
				return;
			}
			if ( element.type === 'checkbox' || element.type === 'radio' ) {
				if ( element.checked ) {
					values.push( element.value );
				}
				return;
			}
			if ( element.tagName === 'SELECT' ) {
				Array.from( element.selectedOptions ).forEach( ( option ) => values.push( option.value ) );
				return;
			}
			values.push( element.value );
		} );
		return values;
	}

	function setFieldValues( form, name, values ) {
		Array.from( form.elements ).forEach( ( element ) => {
			if ( element.name !== name ) {
				return;
			}
			if ( element.type === 'checkbox' || element.type === 'radio' ) {
				element.checked = values.includes( element.value );
			} else if ( element.tagName === 'SELECT' ) {
				Array.from( element.options ).forEach( ( option ) => {
					option.selected = values.includes( option.value );
				} );
			} else {
				element.value = values.length ? values[ 0 ] : '';
			}
			element.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			element.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
	}

	function getFieldNames( container ) {
		const names = [];
		container.querySelectorAll( 'input[name], select[name], textarea[name]' ).forEach( ( element ) => {
			if ( ! names.includes( element.name ) && ! OWN_FIELD_NAMES.includes( element.name ) ) {
				names.push( element.name );
			}
		} );
		return names;
	}

	const sameValues = ( a, b ) => a.length === b.length && a.every( ( value, index ) => value === b[ index ] );

	/**
	 * The text of a tab, without its "unsaved changes" dot
	 */
	const getLabel = ( element ) => ( element.querySelector( '.gato-sidenav__label' ) || element ).textContent.trim();

	/**
	 * Primary tabs on a single line: those that do not fit go
	 * under "More", keeping the active one always visible
	 */
	function initMoreTabs( page ) {
		const wrapper = page.querySelector( ':scope > .nav-tab-container > .gato-tabs' );
		const more = wrapper && wrapper.querySelector( '.gato-tabs__more' );
		if ( ! more ) {
			return { refresh() {} };
		}
		const tabs = Array.from( wrapper.querySelectorAll( ':scope > a.nav-tab' ) );
		const button = more.querySelector( '.gato-tabs__more-button' );
		const label = more.querySelector( '.gato-tabs__more-label' );
		const menu = more.querySelector( '.gato-tabs__menu' );

		const closeMenu = () => {
			menu.hidden = true;
			button.setAttribute( 'aria-expanded', 'false' );
		};

		const layout = () => {
			tabs.forEach( ( tab ) => tab.classList.remove( 'is-overflowing' ) );
			more.hidden = true;
			const available = wrapper.clientWidth;
			const widths = tabs.map( ( tab ) => tab.getBoundingClientRect().width + 8 );
			const total = widths.reduce( ( sum, width ) => sum + width, 0 );
			if ( total <= available ) {
				menu.replaceChildren();
				closeMenu();
				return;
			}
			more.hidden = false;
			const activeIndex = Math.max( 0, tabs.findIndex( ( tab ) => tab.classList.contains( 'nav-tab-active' ) ) );
			let budget = available - more.getBoundingClientRect().width - 16 - widths[ activeIndex ];
			let isFitting = true;
			const overflowing = [];
			tabs.forEach( ( tab, index ) => {
				if ( index === activeIndex ) {
					return;
				}
				if ( isFitting && widths[ index ] <= budget ) {
					budget -= widths[ index ];
					return;
				}
				isFitting = false;
				overflowing.push( tab );
			} );
			overflowing.forEach( ( tab ) => tab.classList.add( 'is-overflowing' ) );
			label.textContent = format( l10n.more, overflowing.length );
			menu.replaceChildren( ...overflowing.map( ( tab ) => {
				const item = document.createElement( 'button' );
				item.type = 'button';
				item.className = 'gato-tabs__menu-item';
				item.setAttribute( 'role', 'menuitem' );
				item.textContent = getLabel( tab );
				const dot = tab.querySelector( '.gato-dot' );
				if ( dot && ! dot.hidden ) {
					item.append( dot.cloneNode( true ) );
				}
				item.addEventListener( 'click', () => {
					closeMenu();
					tab.click();
				} );
				return item;
			} ) );
			const moreDot = button.querySelector( '.gato-dot' );
			moreDot.hidden = ! overflowing.some( ( tab ) => ! tab.querySelector( '.gato-dot' ).hidden );
		};

		button.addEventListener( 'click', () => {
			const isOpen = ! menu.hidden;
			menu.hidden = isOpen;
			button.setAttribute( 'aria-expanded', String( ! isOpen ) );
		} );
		document.addEventListener( 'click', ( event ) => {
			if ( ! more.contains( event.target ) ) {
				closeMenu();
			}
		} );
		document.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' ) {
				closeMenu();
			}
		} );
		tabs.forEach( ( tab ) => tab.addEventListener( 'click', () => window.setTimeout( layout, 0 ) ) );
		window.addEventListener( 'resize', layout );
		layout();
		return { refresh: layout };
	}

	/**
	 * Show (or go to) the panel of a setting: its primary tab,
	 * and the tab down the side of its section
	 */
	function revealSetting( page, setting ) {
		const primaryPanel = setting.closest( '#gatographql-primary-settings-nav-tab-content > .tab-content' );
		if ( primaryPanel && primaryPanel.style.display === 'none' ) {
			const tab = page.querySelector( ':scope > .nav-tab-container > .nav-tab-wrapper > a.nav-tab[href="#' + CSS.escape( primaryPanel.id ) + '"]' );
			if ( tab ) {
				tab.click();
			}
		}
		const section = setting.closest( '.gatographql-settings-section' );
		if ( section ) {
			page.dispatchEvent( new CustomEvent( 'gato:go-to-section', { detail: { section } } ) );
		}
	}

	function getSettingPath( page, setting ) {
		const parts = [];
		const primaryPanel = setting.closest( '#gatographql-primary-settings-nav-tab-content > .tab-content' );
		if ( primaryPanel ) {
			const tab = page.querySelector( ':scope > .nav-tab-container > .nav-tab-wrapper > a.nav-tab[href="#' + CSS.escape( primaryPanel.id ) + '"]' );
			if ( tab ) {
				parts.push( getLabel( tab ) );
			}
		}
		const modulePanel = setting.closest( '.gatographql-settings-section' );
		if ( modulePanel && modulePanel.dataset.moduleName ) {
			parts.push( modulePanel.dataset.moduleName );
		}
		return parts.join( ' › ' );
	}

	/**
	 * The address opens the page on the tab and section shown, as when
	 * reloading it
	 */
	function setAddress( categoryID, sectionID ) {
		const url = new URL( window.location.href );
		url.searchParams.set( 'category', categoryID );
		if ( sectionID ) {
			url.searchParams.set( 'module', sectionID );
		} else {
			url.searchParams.delete( 'module' );
		}
		window.history.replaceState( window.history.state, '', url.toString() );
	}

	/**
	 * Clicking a tab puts it in the address, with the section it shows
	 * when it has sections down its side
	 */
	function initTabAddress( page ) {
		page.querySelectorAll( ':scope > .nav-tab-container > .nav-tab-wrapper > a.nav-tab[href^="#"]' ).forEach( ( tab ) => {
			tab.addEventListener( 'click', () => {
				const panelID = tab.getAttribute( 'href' ).slice( 1 );
				const sideTab = document.getElementById( panelID ).querySelector( '.gato-sidenav > a.nav-tab-active[data-tab-target]' );
				setAddress( panelID, sideTab ? sideTab.dataset.tabTarget.slice( 1 ) : null );
			} );
		} );
	}

	/**
	 * The tabs down the side of a primary tab: the panel shows the
	 * section of the active tab alone, and clicking a tab shows its own.
	 * PHP prints the section the address names (or the first one) and
	 * hides the others, so the page opens on it also without JavaScript,
	 * where each tab is a link to the page opened on its section. All the
	 * sections stay in the form, so saving submits the hidden ones too.
	 */
	function initSectionNav( page ) {
		const navs = Array.from( page.querySelectorAll( '.gato-sidenav' ) ).map( ( wrapper ) => {
			const links = Array.from( wrapper.querySelectorAll( ':scope > a.nav-tab[data-tab-target]' ) );
			return {
				panel: wrapper.closest( '#gatographql-primary-settings-nav-tab-content > .tab-content' ),
				container: wrapper.parentElement,
				links,
				sections: links.map( ( link ) => document.querySelector( link.dataset.tabTarget ) ),
			};
		} ).filter( ( nav ) => nav.panel && nav.sections.every( Boolean ) );
		if ( ! navs.length ) {
			return;
		}

		/**
		 * The bottom of what stays on top of the page as it scrolls:
		 * the admin bar, and the top of the page with the Save button
		 */
		const getStickyBottom = () => {
			const top = page.querySelector( '.gato-settings__top' );
			if ( top && getComputedStyle( top ).position === 'sticky' ) {
				return top.getBoundingClientRect().bottom;
			}
			const adminBar = document.getElementById( 'wpadminbar' );
			return adminBar && getComputedStyle( adminBar ).position === 'fixed' ? adminBar.getBoundingClientRect().bottom : 0;
		};

		/**
		 * The nav stays in view only within its container. When the
		 * section shown is shorter than the admin menu, the menu makes the
		 * page scroll, so the container reaches down to the menu's end.
		 */
		const adminMenu = document.getElementById( 'adminmenuwrap' );
		const content = document.getElementById( 'wpbody-content' );
		const fitContainers = () => {
			navs.forEach( ( nav ) => nav.container.style.removeProperty( 'min-height' ) );
			const nav = navs.find( ( candidate ) => candidate.container.offsetParent );
			if ( ! nav || ! adminMenu || ! content ) {
				return;
			}
			const slack = adminMenu.getBoundingClientRect().bottom - content.getBoundingClientRect().bottom;
			if ( slack > 0 ) {
				nav.container.style.minHeight = ( nav.container.offsetHeight + slack ) + 'px';
			}
		};
		let isFitPending = false;
		const scheduleFit = () => {
			if ( isFitPending ) {
				return;
			}
			isFitPending = true;
			window.requestAnimationFrame( () => {
				isFitPending = false;
				fitContainers();
			} );
		};

		const show = ( nav, index ) => {
			nav.links.forEach( ( link, linkIndex ) => link.classList.toggle( 'nav-tab-active', linkIndex === index ) );
			nav.sections.forEach( ( section, sectionIndex ) => {
				section.hidden = sectionIndex !== index;
				// tabpanel.js shows the target of the tab clicked
				section.style.removeProperty( 'display' );
			} );
			setAddress( nav.panel.id, nav.sections[ index ].id );
			scheduleFit();
		};

		/**
		 * Clicking a tab shows its section from its top, with the focus
		 * on its title, for the keyboard and screen readers
		 */
		const goTo = ( nav, index ) => {
			show( nav, index );
			const top = nav.container.getBoundingClientRect().top;
			const stickyBottom = getStickyBottom();
			if ( top < stickyBottom ) {
				window.scrollTo( { top: window.scrollY + top - stickyBottom - 12 } );
			}
			const title = nav.sections[ index ].querySelector( '.gato-module__title' );
			if ( title ) {
				title.setAttribute( 'tabindex', '-1' );
				title.focus( { preventScroll: true } );
			}
		};

		navs.forEach( ( nav ) => nav.links.forEach( ( link, index ) => {
			link.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				goTo( nav, index );
			} );
		} ) );

		/**
		 * A search result, or a change listed by the Save bar, shows
		 * the section of its setting
		 */
		page.addEventListener( 'gato:go-to-section', ( event ) => {
			const nav = navs.find( ( candidate ) => candidate.sections.includes( event.detail.section ) );
			if ( nav ) {
				show( nav, nav.sections.indexOf( event.detail.section ) );
			}
		} );

		page.querySelectorAll( ':scope > .nav-tab-container > .nav-tab-wrapper > a.nav-tab' ).forEach( ( tab ) => {
			tab.addEventListener( 'click', scheduleFit );
		} );

		if ( typeof window.ResizeObserver === 'function' ) {
			const observer = new window.ResizeObserver( scheduleFit );
			navs.forEach( ( nav ) => nav.sections.forEach( ( section ) => observer.observe( section ) ) );
			if ( adminMenu ) {
				observer.observe( adminMenu );
			}
		}
		window.addEventListener( 'resize', scheduleFit );
		scheduleFit();
	}

	/**
	 * Search all settings, across all tabs
	 */
	function initSearch( page ) {
		const search = page.querySelector( '.gato-search' );
		if ( ! search ) {
			return;
		}
		const input = search.querySelector( '.gato-search__input' );
		const results = search.querySelector( '.gato-search__results' );
		const settings = Array.from( page.querySelectorAll( '.gato-setting[data-search]' ) );
		let activeIndex = -1;

		const close = () => {
			results.hidden = true;
			results.replaceChildren();
			activeIndex = -1;
		};
		const goTo = ( setting ) => {
			close();
			revealSetting( page, setting );
			setting.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			setting.classList.remove( 'is-found' );
			// Restart the animation
			void setting.offsetWidth;
			setting.classList.add( 'is-found' );
			const control = setting.querySelector( 'input:not([type=hidden]), select, textarea' );
			if ( control ) {
				control.focus( { preventScroll: true } );
			}
		};
		const render = () => {
			const terms = input.value.trim().toLowerCase().split( /\s+/ ).filter( Boolean );
			if ( ! terms.length || input.value.trim().length < 2 ) {
				close();
				return;
			}
			const matches = settings.filter( ( setting ) => terms.every( ( term ) => setting.dataset.search.includes( term ) ) ).slice( 0, 30 );
			activeIndex = -1;
			if ( ! matches.length ) {
				const empty = document.createElement( 'div' );
				empty.className = 'gato-search__empty';
				empty.textContent = l10n.noResults;
				results.replaceChildren( empty );
				results.hidden = false;
				return;
			}
			results.replaceChildren( ...matches.map( ( setting ) => {
				const item = document.createElement( 'button' );
				item.type = 'button';
				item.className = 'gato-search__result';
				item.setAttribute( 'role', 'option' );
				const title = document.createElement( 'span' );
				title.className = 'gato-search__result-title';
				title.textContent = setting.dataset.title || setting.dataset.search.slice( 0, 80 );
				const path = document.createElement( 'span' );
				path.className = 'gato-search__result-path';
				path.textContent = getSettingPath( page, setting );
				item.append( title, path );
				item.addEventListener( 'click', () => goTo( setting ) );
				return item;
			} ) );
			results.hidden = false;
		};
		const setActive = ( index ) => {
			const items = Array.from( results.querySelectorAll( '.gato-search__result' ) );
			if ( ! items.length ) {
				return;
			}
			activeIndex = ( index + items.length ) % items.length;
			items.forEach( ( item, itemIndex ) => item.classList.toggle( 'is-active', itemIndex === activeIndex ) );
			items[ activeIndex ].scrollIntoView( { block: 'nearest' } );
		};

		input.addEventListener( 'input', render );
		input.addEventListener( 'focus', render );
		input.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'ArrowDown' ) {
				event.preventDefault();
				setActive( activeIndex + 1 );
			} else if ( event.key === 'ArrowUp' ) {
				event.preventDefault();
				setActive( activeIndex - 1 );
			} else if ( event.key === 'Enter' ) {
				event.preventDefault();
				const items = results.querySelectorAll( '.gato-search__result' );
				const item = items[ Math.max( 0, activeIndex ) ];
				if ( item ) {
					item.click();
				}
			} else if ( event.key === 'Escape' ) {
				close();
			}
		} );
		document.addEventListener( 'click', ( event ) => {
			if ( ! search.contains( event.target ) ) {
				close();
			}
		} );
	}

	/**
	 * A setting that applies only when another one has some value
	 */
	function initDependencies( page ) {
		const dependents = Array.from( page.querySelectorAll( '.gato-setting[data-depends-on]' ) );
		if ( ! dependents.length ) {
			return;
		}
		const update = () => {
			dependents.forEach( ( setting ) => {
				const form = setting.closest( 'form' ) || page;
				const dependsOn = JSON.parse( setting.dataset.dependsOn );
				const isActive = Object.keys( dependsOn ).every( ( name ) => {
					const element = form.querySelector( '[name="' + CSS.escape( name ) + '"]' );
					if ( ! element ) {
						return true;
					}
					const values = form.tagName === 'FORM' ? getFieldValues( form, name ) : [];
					const value = values.length ? values[ 0 ] : '';
					return dependsOn[ name ].includes( value );
				} );
				setting.classList.toggle( 'is-inactive', ! isActive );
			} );
		};
		page.addEventListener( 'change', update );
		update();
	}

	/**
	 * A button group that does not fit on one line is shown as a
	 * list, one option below the other, instead of wrapping
	 */
	function initButtonGroups( page ) {
		const groups = Array.from( page.querySelectorAll( '.gato-seg' ) );
		if ( ! groups.length || ! window.ResizeObserver ) {
			return;
		}
		const fit = ( group ) => {
			group.classList.remove( 'is-stacked' );
			const options = Array.from( group.children );
			if ( options.length < 2 || ! group.offsetParent ) {
				return;
			}
			const top = options[ 0 ].offsetTop;
			group.classList.toggle( 'is-stacked', options.some( ( option ) => option.offsetTop !== top ) );
		};
		const observer = new ResizeObserver( ( entries ) => {
			entries.forEach( ( entry ) => entry.target.querySelectorAll( '.gato-seg' ).forEach( fit ) );
		} );
		const containers = new Set( groups.map( ( group ) => group.closest( '.gato-grid__row, .gato-setting' ) || group.parentElement ) );
		containers.forEach( ( container ) => observer.observe( container ) );
	}

	/**
	 * Why the value of a JSON textarea is not valid JSON,
	 * or an empty string when it is
	 */
	function getJSONError( textarea ) {
		if ( textarea.value.trim() === '' ) {
			return '';
		}
		try {
			JSON.parse( textarea.value );
		} catch ( exception ) {
			return format( l10n.invalidJSON, exception.message );
		}
		return '';
	}

	/**
	 * The JSON textareas within the element whose value is not valid JSON
	 */
	function getInvalidJSONFields( element ) {
		return Array.from( element.querySelectorAll( 'textarea[data-json]' ) ).filter( ( textarea ) => textarea.value !== textarea.defaultValue && getJSONError( textarea ) !== '' );
	}

	/**
	 * The name of a JSON field, with its section, as several
	 * sections may have a field with the same title
	 */
	function getJSONFieldName( textarea ) {
		const setting = textarea.closest( '.gato-setting' );
		const title = setting && setting.querySelector( '.gato-setting__title > label, .gato-setting__title > span' );
		const section = textarea.closest( '.gatographql-settings-section' );
		return [
			section && section.dataset.moduleName,
			title ? title.textContent.trim() : textarea.name,
		].filter( Boolean ).join( ' › ' );
	}

	/**
	 * Show the setting of a JSON field that is not valid, with its error,
	 * and place the cursor in it
	 */
	function goToInvalidJSONField( page, textarea ) {
		const setting = textarea.closest( '.gato-setting' ) || textarea;
		revealSetting( page, setting );
		textarea.dispatchEvent( new CustomEvent( 'gato:check-json' ) );
		setting.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		textarea.focus( { preventScroll: true } );
	}

	/**
	 * JSON textareas: on leaving the field, indent its value,
	 * or say why it is not valid JSON
	 */
	function initJSONFields( page ) {
		page.querySelectorAll( 'textarea[data-json]' ).forEach( ( textarea ) => {
			const error = document.getElementById( textarea.getAttribute( 'aria-describedby' ) );
			const showError = ( message ) => {
				const wasInvalid = textarea.getAttribute( 'aria-invalid' ) === 'true';
				textarea.setAttribute( 'aria-invalid', String( message !== '' ) );
				if ( error ) {
					error.textContent = message;
					error.hidden = message === '';
				}
				if ( wasInvalid !== ( message !== '' ) ) {
					textarea.dispatchEvent( new CustomEvent( 'gato:json-checked', { bubbles: true } ) );
				}
			};
			const check = ( reformat ) => {
				const message = getJSONError( textarea );
				showError( message );
				if ( message !== '' || textarea.value.trim() === '' ) {
					return;
				}
				const value = textarea.value;
				const parsed = JSON.parse( value );
				const formatted = JSON.stringify( parsed, null, 4 );
				if ( reformat && formatted !== value && value !== textarea.defaultValue ) {
					textarea.value = formatted;
					textarea.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				}
			};
			textarea.addEventListener( 'blur', () => check( true ) );
			textarea.addEventListener( 'gato:check-json', () => check( false ) );
			textarea.addEventListener( 'input', () => {
				if ( textarea.getAttribute( 'aria-invalid' ) === 'true' ) {
					check( false );
				}
			} );
		} );
	}

	/**
	 * Password fields: show or hide the value
	 */
	function initPasswordToggles( page ) {
		page.querySelectorAll( '.gato-password-toggle' ).forEach( ( button ) => {
			const input = document.getElementById( button.getAttribute( 'aria-controls' ) );
			if ( ! input ) {
				return;
			}
			button.addEventListener( 'click', () => {
				const show = input.type === 'password';
				input.type = show ? 'text' : 'password';
				button.setAttribute( 'aria-pressed', String( show ) );
				const label = show ? button.dataset.labelHide : button.dataset.labelShow;
				button.setAttribute( 'aria-label', label );
				button.title = label;
				const icon = button.querySelector( '.dashicons' );
				icon.classList.toggle( 'dashicons-visibility', ! show );
				icon.classList.toggle( 'dashicons-hidden', show );
			} );
		} );
	}

	/**
	 * An entry with buttons beside it (eg: a license key): once its value
	 * is changed or cleared, the button of that edit replaces them, as the
	 * step to take. The button that acts on all the entries at once counts
	 * the steps to take, and says what it does.
	 */
	function initEntryEdits( page ) {
		page.querySelectorAll( 'form' ).forEach( ( form ) => {
			const rows = Array.from( form.querySelectorAll( '.gato-grid__row' ) ).filter( ( row ) => row.querySelector( '[data-entry-edit]' ) && row.querySelector( 'input.gato-input' ) );
			if ( ! rows.length ) {
				return;
			}
			const batchButtons = form.querySelectorAll( '[data-entry-batch]' );
			const update = ( row ) => {
				const input = row.querySelector( 'input.gato-input' );
				const value = input.value.trim();
				const storedValue = input.defaultValue.trim();
				let edit = null;
				if ( value !== storedValue ) {
					edit = value === '' ? 'cleared' : 'changed';
				}
				row.querySelectorAll( '[data-entry-edit]' ).forEach( ( button ) => {
					button.hidden = button.dataset.entryEdit !== edit;
				} );
				row.querySelectorAll( '[data-entry-step], .gato-entry-menu' ).forEach( ( actions ) => {
					actions.hidden = edit !== null;
				} );
				if ( edit === null && value !== '' && row.querySelector( '[data-entry-step]' ) ) {
					return 'changed';
				}
				return edit;
			};
			const updateAll = () => {
				const edits = rows.map( update ).filter( Boolean );
				const changed = edits.filter( ( edit ) => edit === 'changed' ).length;
				const cleared = edits.length - changed;
				batchButtons.forEach( ( button ) => {
					const labels = button.dataset;
					let label = labels.labelNone;
					if ( changed > 0 && cleared > 0 ) {
						label = format( labels.labelMixed, edits.length );
					} else if ( changed > 0 ) {
						label = changed === 1 ? labels.labelChangedOne : format( labels.labelChangedMany, changed );
					} else if ( cleared > 0 ) {
						label = cleared === 1 ? labels.labelClearedOne : format( labels.labelClearedMany, cleared );
					}
					button.value = label;
					button.disabled = edits.length === 0;
				} );
			};
			rows.forEach( ( row ) => row.querySelector( 'input.gato-input' ).addEventListener( 'input', updateAll ) );
			updateAll();
		} );
	}

	/**
	 * Enter in a field does what that field is for, instead of submitting
	 * its form through the form's first submit button (which may be the
	 * hidden button of another entry): in a field the form doesn't submit
	 * (eg: a filter), nothing; in an entry with buttons beside it (eg: a
	 * license key), the step its button takes; in a tab saved with the
	 * others, "Save all changes".
	 */
	function initEnterKey( page ) {
		const NON_TEXT_TYPES = [ 'button', 'submit', 'reset', 'checkbox', 'radio', 'file', 'image' ];
		page.addEventListener( 'keydown', ( event ) => {
			const input = event.target;
			if ( event.key !== 'Enter' || ! ( input instanceof HTMLInputElement ) || NON_TEXT_TYPES.includes( input.type ) ) {
				return;
			}
			if ( ! input.name ) {
				event.preventDefault();
				return;
			}
			const row = input.closest( '.gato-grid__row' );
			if ( row && row.querySelector( '[data-entry-edit]' ) ) {
				event.preventDefault();
				const step = Array.from( row.querySelectorAll( '[data-entry-edit], [data-entry-step]' ) ).find( ( button ) => ! button.hidden );
				if ( step ) {
					step.click();
				}
				return;
			}
			const saveButton = page.querySelector( '.gato-savebar__save' );
			if ( page.classList.contains( 'has-save-all' ) && input.form && input.form.dataset.saveWithOthers === '1' && saveButton ) {
				event.preventDefault();
				if ( ! saveButton.disabled ) {
					saveButton.click();
				}
			}
		} );
	}

	/**
	 * A textarea with an entry per line, as a tag input. The
	 * textarea stays in the form, and is what is submitted.
	 */
	function initTags( page ) {
		page.querySelectorAll( 'textarea[data-tags]' ).forEach( ( textarea ) => {
			const box = document.createElement( 'div' );
			box.className = 'gato-tags';
			const input = document.createElement( 'input' );
			input.type = 'text';
			input.className = 'gato-tags__input';
			input.placeholder = textarea.placeholder || l10n.addEntry;
			input.setAttribute( 'aria-label', l10n.addEntry );
			if ( textarea.id ) {
				input.id = textarea.id + '__entry';
				const label = page.querySelector( 'label[for="' + CSS.escape( textarea.id ) + '"]' );
				if ( label ) {
					label.htmlFor = input.id;
				}
			}

			const getEntries = () => textarea.value.split( '\n' ).map( ( entry ) => entry.trim() ).filter( ( entry ) => entry !== '' );
			const setEntries = ( entries ) => {
				textarea.value = entries.join( '\n' );
				textarea.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				textarea.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			};
			const render = () => {
				box.querySelectorAll( '.gato-tags__tag' ).forEach( ( tag ) => tag.remove() );
				getEntries().forEach( ( entry, index ) => {
					const tag = document.createElement( 'span' );
					tag.className = 'gato-tags__tag';
					tag.textContent = entry;
					const remove = document.createElement( 'button' );
					remove.type = 'button';
					remove.className = 'gato-tags__remove';
					remove.textContent = '×';
					remove.setAttribute( 'aria-label', format( l10n.removeEntry, entry ) );
					remove.addEventListener( 'click', () => {
						const entries = getEntries();
						entries.splice( index, 1 );
						setEntries( entries );
						input.focus();
					} );
					tag.append( remove );
					box.insertBefore( tag, input );
				} );
			};
			const addEntries = ( text ) => {
				const added = text.split( /\n/ ).map( ( entry ) => entry.trim() ).filter( ( entry ) => entry !== '' );
				if ( ! added.length ) {
					return;
				}
				setEntries( getEntries().concat( added ) );
			};

			input.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Enter' ) {
					event.preventDefault();
					addEntries( input.value );
					input.value = '';
				} else if ( event.key === 'Backspace' && input.value === '' ) {
					const entries = getEntries();
					if ( entries.length ) {
						entries.pop();
						setEntries( entries );
					}
				}
			} );
			input.addEventListener( 'blur', () => {
				addEntries( input.value );
				input.value = '';
			} );
			input.addEventListener( 'paste', ( event ) => {
				const text = ( event.clipboardData || window.clipboardData ).getData( 'text' );
				if ( text.includes( '\n' ) ) {
					event.preventDefault();
					addEntries( text );
				}
			} );
			box.addEventListener( 'click', ( event ) => {
				if ( event.target === box ) {
					input.focus();
				}
			} );
			textarea.addEventListener( 'change', render );

			box.append( input );
			textarea.hidden = true;
			textarea.insertAdjacentElement( 'afterend', box );
			render();
		} );
	}

	/**
	 * Checklists: count, and filter when long
	 */
	function initChecklists( page ) {
		page.querySelectorAll( '.gato-checklist' ).forEach( ( checklist ) => {
			const count = checklist.querySelector( '.gato-checklist__count' );
			const filter = checklist.querySelector( '[data-checklist-filter]' );
			const items = Array.from( checklist.querySelectorAll( '.gato-checklist__item' ) );
			const update = () => {
				const checked = items.filter( ( item ) => item.querySelector( 'input' ).checked ).length;
				count.textContent = format( l10n.selectedCount, checked, items.length );
			};
			if ( filter ) {
				filter.placeholder = l10n.filter;
				filter.setAttribute( 'aria-label', l10n.filter );
				filter.addEventListener( 'input', () => {
					const term = filter.value.trim().toLowerCase();
					items.forEach( ( item ) => {
						item.hidden = term !== '' && ! item.dataset.search.includes( term );
					} );
				} );
			}
			checklist.addEventListener( 'change', update );
			update();
		} );
	}

	/**
	 * Grids: "Set all to", and filter the entries when there are many
	 */
	function initGrids( page ) {
		page.querySelectorAll( '[data-grid]' ).forEach( ( grid ) => {
			const form = grid.closest( 'form' );
			const rows = Array.from( grid.querySelectorAll( '.gato-grid__row' ) );
			const filter = grid.querySelector( '[data-grid-filter]' );

			grid.querySelectorAll( '[data-set-all]' ).forEach( ( link ) => {
				link.addEventListener( 'click', ( event ) => {
					event.preventDefault();
					if ( ! form ) {
						return;
					}
					rows.filter( ( row ) => ! row.hidden ).forEach( ( row ) => {
						const element = row.querySelector( 'input[name], select[name]' );
						if ( element ) {
							setFieldValues( form, element.name, [ link.dataset.setAll ] );
						}
					} );
				} );
			} );
			if ( filter ) {
				filter.placeholder = l10n.filter;
				filter.setAttribute( 'aria-label', l10n.filter );
				filter.addEventListener( 'input', () => {
					const term = filter.value.trim().toLowerCase();
					rows.forEach( ( row ) => {
						row.hidden = term !== '' && ! row.dataset.search.includes( term );
					} );
				} );
			}
			initGridSummary( grid, rows );
		} );
	}

	/**
	 * The option an entry of a grid has, by its label
	 */
	function getGridEntryOptionLabel( row ) {
		const radio = row.querySelector( 'input[type=radio]:checked' );
		if ( radio ) {
			return radio.closest( 'label' ).textContent.trim();
		}
		const select = row.querySelector( 'select' );
		return select && select.selectedOptions.length ? select.selectedOptions[ 0 ].textContent.trim() : '';
	}

	/**
	 * What the entries of a grid are set to, in one line: each option
	 * with how many entries have it, the most common first, or with the
	 * names of its entries when there are only a few
	 */
	const GRID_SUMMARY_MAX_NAMES = 3;
	function getGridSummary( rows ) {
		const entriesByOption = new Map();
		rows.forEach( ( row ) => {
			const option = getGridEntryOptionLabel( row );
			if ( ! entriesByOption.has( option ) ) {
				entriesByOption.set( option, [] );
			}
			const label = row.querySelector( '.gato-grid__label-text' );
			entriesByOption.get( option ).push( label ? label.textContent.trim() : '' );
		} );
		const options = Array.from( entriesByOption.entries() ).sort( ( a, b ) => b[ 1 ].length - a[ 1 ].length );
		if ( options.length === 1 ) {
			return format( l10n.gridSummaryAll, options[ 0 ][ 0 ], options[ 0 ][ 1 ].length );
		}
		return options.map( ( [ option, entries ], index ) => format(
			l10n.gridSummaryEntry,
			option,
			index > 0 && entries.length <= GRID_SUMMARY_MAX_NAMES ? entries.join( ', ' ) : entries.length
		) ).join( ' · ' );
	}

	/**
	 * A grid with a summary shows what its entries are set to, and
	 * its entries once the user clicks "Customize"
	 */
	function initGridSummary( grid, rows ) {
		const summary = grid.querySelector( ':scope > [data-grid-summary]' );
		if ( ! summary ) {
			return;
		}
		const text = summary.querySelector( '.gato-grid-summary__text' );
		const toggle = summary.querySelector( '.gato-grid-summary__toggle' );
		const entries = document.getElementById( toggle.getAttribute( 'aria-controls' ) );
		const setExpanded = ( isExpanded ) => {
			entries.hidden = ! isExpanded;
			toggle.setAttribute( 'aria-expanded', String( isExpanded ) );
			toggle.textContent = isExpanded ? toggle.dataset.labelExpanded : toggle.dataset.labelCollapsed;
		};
		const update = () => {
			text.textContent = getGridSummary( rows );
		};
		toggle.addEventListener( 'click', () => setExpanded( entries.hidden ) );
		grid.addEventListener( 'change', update );
		setExpanded( false );
		update();
	}

	/**
	 * Track the unsaved changes, and save the changes of all
	 * tabs at once
	 */
	function initSaveAll( page, moreTabs ) {
		const bar = page.querySelector( '.gato-savebar' );
		const forms = Array.from( page.querySelectorAll( 'form.gato-settings-form' ) );
		if ( ! forms.length ) {
			return;
		}
		const savableForms = forms.filter( ( form ) => form.dataset.saveWithOthers === '1' );
		const canSaveAll = !! bar && !! page.dataset.saveAllUrl && savableForms.length > 0;
		const status = bar && bar.querySelector( '.gato-savebar__status' );
		const saveButton = bar && bar.querySelector( '.gato-savebar__save' );
		const discardButton = bar && bar.querySelector( '.gato-savebar__discard' );
		const submittingForms = new Set();
		let isSaving = false;

		/**
		 * The values on page load, per form and field
		 */
		const initialValues = new Map();
		const takeSnapshot = () => {
			forms.forEach( ( form ) => {
				const snapshot = new Map();
				getFieldNames( form ).forEach( ( name ) => snapshot.set( name, getFieldValues( form, name ) ) );
				initialValues.set( form, snapshot );
			} );
		};

		const getChangedSettings = ( form ) => {
			const snapshot = initialValues.get( form );
			if ( ! snapshot ) {
				return [];
			}
			return Array.from( form.querySelectorAll( '.gato-setting' ) ).filter( ( setting ) => getFieldNames( setting ).some(
				( name ) => snapshot.has( name ) && ! sameValues( snapshot.get( name ), getFieldValues( form, name ) )
			) );
		};

		const getTab = ( form ) => page.querySelector( ':scope > .nav-tab-container > .nav-tab-wrapper > a.nav-tab[href="#' + CSS.escape( form.dataset.categoryId ) + '"]' );

		const update = () => {
			const changedByForm = new Map();
			forms.forEach( ( form ) => changedByForm.set( form, getChangedSettings( form ) ) );

			forms.forEach( ( form ) => {
				const changed = changedByForm.get( form );
				form.querySelectorAll( '.gato-setting' ).forEach( ( setting ) => {
					setting.classList.toggle( 'is-changed', changed.includes( setting ) );
				} );
				const tab = getTab( form );
				if ( tab ) {
					tab.querySelector( '.gato-dot' ).hidden = changed.length === 0;
				}
				form.querySelectorAll( '.gatographql-settings-section' ).forEach( ( section ) => {
					const sideTab = page.querySelector( 'a.nav-tab[data-tab-target="#' + CSS.escape( section.id ) + '"]' );
					if ( sideTab ) {
						sideTab.querySelector( '.gato-dot' ).hidden = ! changed.some( ( setting ) => section.contains( setting ) );
					}
				} );
			} );
			moreTabs.refresh();

			if ( ! canSaveAll || isSaving ) {
				return;
			}
			const changedForms = savableForms.filter( ( form ) => changedByForm.get( form ).length > 0 );
			const total = changedForms.reduce( ( sum, form ) => sum + changedByForm.get( form ).length, 0 );
			const invalidJSONFields = Array.from( page.querySelectorAll( 'textarea[data-json][aria-invalid="true"]' ) ).filter( ( textarea ) => changedForms.includes( textarea.form ) && textarea.value !== textarea.defaultValue );
			saveButton.disabled = total === 0 || invalidJSONFields.length > 0;
			discardButton.disabled = total === 0;
			status.classList.remove( 'is-error' );
			if ( total === 0 ) {
				status.textContent = l10n.noChanges;
				return;
			}
			status.replaceChildren();
			if ( invalidJSONFields.length ) {
				const strong = document.createElement( 'strong' );
				strong.textContent = invalidJSONFields.length === 1 ? l10n.oneInvalidJSON : format( l10n.manyInvalidJSON, invalidJSONFields.length );
				status.append( strong, ' ' );
				invalidJSONFields.forEach( ( textarea, index ) => {
					if ( index > 0 ) {
						status.append( ' · ' );
					}
					const link = document.createElement( 'a' );
					link.href = '#' + textarea.id;
					link.textContent = getJSONFieldName( textarea );
					link.addEventListener( 'click', ( event ) => {
						event.preventDefault();
						goToInvalidJSONField( page, textarea );
					} );
					status.append( link );
				} );
				status.classList.add( 'is-error' );
				return;
			}
			const strong = document.createElement( 'strong' );
			strong.textContent = total === 1 ? l10n.oneChange : format( l10n.manyChanges, total );
			status.append( strong, ' ' );
			changedForms.forEach( ( form, index ) => {
				if ( index > 0 ) {
					status.append( ' · ' );
				}
				const link = document.createElement( 'a' );
				link.href = '#' + form.dataset.categoryId;
				link.textContent = form.dataset.categoryName + ' (' + changedByForm.get( form ).length + ')';
				link.addEventListener( 'click', ( event ) => {
					event.preventDefault();
					revealSetting( page, changedByForm.get( form )[ 0 ] );
					changedByForm.get( form )[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'center' } );
				} );
				status.append( link );
			} );
		};

		const isDirty = () => forms.some( ( form ) => ! submittingForms.has( form ) && getChangedSettings( form ).length > 0 );

		/**
		 * The fields of the form to submit: the option's own values
		 */
		const getEntries = ( form ) => {
			const entries = [];
			const seen = new Set();
			const optionNamePrefix = form.dataset.optionsFormName + '[';
			new FormData( form ).forEach( ( value, name ) => {
				if ( ! name.startsWith( optionNamePrefix ) || typeof value !== 'string' ) {
					return;
				}
				// A repeated name that is not a list is submitted once
				if ( ! name.endsWith( '[]' ) ) {
					if ( seen.has( name ) ) {
						return;
					}
					seen.add( name );
				}
				entries.push( [ name, value ] );
			} );
			return entries;
		};

		const getRedirectURL = () => {
			const url = new URL( window.location.href );
			url.searchParams.delete( 'settings-updated' );
			const activeTab = page.querySelector( ':scope > .nav-tab-container > .nav-tab-wrapper > a.nav-tab-active' );
			if ( activeTab ) {
				const categoryID = activeTab.getAttribute( 'href' ).replace( /^#/, '' );
				url.searchParams.set( 'category', categoryID );
				const panel = document.getElementById( categoryID );
				const activeSideTab = panel && panel.querySelector( 'a.nav-tab.nav-tab-active[data-tab-target]' );
				if ( activeSideTab ) {
					url.searchParams.set( 'module', activeSideTab.dataset.tabTarget.replace( /^#/, '' ) );
				} else {
					url.searchParams.delete( 'module' );
				}
			}
			url.hash = '';
			return url.toString();
		};

		/**
		 * The fields of the request, the meta ones first, so that
		 * PHP drops the fields past max_input_vars, never these
		 */
		const buildRequestEntries = ( batchForms, isPartial, isFirst ) => {
			const prefix = 'gato-save-all';
			const meta = [ [ 'action', page.dataset.saveAllAction ] ];
			batchForms.forEach( ( form ) => {
				meta.push( [ prefix + '[tabs][]', form.dataset.optionsFormOrigin ] );
				meta.push( [ prefix + '[nonces][' + form.dataset.optionsFormOrigin + ']', form.querySelector( 'input[name="_wpnonce"]' ).value ] );
			} );
			meta.push( [ prefix + '[redirect]', getRedirectURL() ] );
			if ( isPartial ) {
				meta.push( [ prefix + '[isPartial]', '1' ] );
			}
			if ( isFirst ) {
				meta.push( [ prefix + '[isFirst]', '1' ] );
			}
			const fields = batchForms.flatMap( getEntries );
			const fieldCount = meta.length + 1 + fields.length;
			return [ [ prefix + '[fieldCount]', String( fieldCount ) ], ...meta, ...fields ];
		};

		/**
		 * Split the forms into requests that fit within max_input_vars
		 */
		const getBatches = ( changedForms ) => {
			const maxInputVars = Number( page.dataset.maxInputVars ) || 1000;
			const batches = [];
			let batch = [];
			let batchSize = 10;
			for ( const form of changedForms ) {
				const size = getEntries( form ).length + 2;
				if ( size + 10 > maxInputVars ) {
					throw new Error( format( l10n.tooManyFields, form.dataset.categoryName ) );
				}
				if ( batch.length && batchSize + size > maxInputVars ) {
					batches.push( batch );
					batch = [];
					batchSize = 10;
				}
				batch.push( form );
				batchSize += size;
			}
			if ( batch.length ) {
				batches.push( batch );
			}
			return batches;
		};

		const submitNatively = ( entries ) => {
			const form = document.createElement( 'form' );
			form.method = 'post';
			form.action = page.dataset.saveAllUrl;
			form.hidden = true;
			entries.forEach( ( [ name, value ] ) => {
				const input = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = name;
				input.value = value;
				form.append( input );
			} );
			document.body.append( form );
			form.submit();
		};

		const saveAll = async () => {
			const changedForms = savableForms.filter( ( form ) => getChangedSettings( form ).length > 0 );
			if ( ! changedForms.length ) {
				return;
			}
			const invalidJSONFields = changedForms.flatMap( getInvalidJSONFields );
			if ( invalidJSONFields.length ) {
				update();
				goToInvalidJSONField( page, invalidJSONFields[ 0 ] );
				return;
			}
			let batches;
			try {
				batches = getBatches( changedForms );
			} catch ( error ) {
				status.textContent = error.message;
				status.classList.add( 'is-error' );
				return;
			}
			isSaving = true;
			saveButton.disabled = true;
			discardButton.disabled = true;
			status.textContent = l10n.saving;
			try {
				for ( const [ index, batch ] of batches.slice( 0, -1 ).entries() ) {
					const body = new URLSearchParams();
					buildRequestEntries( batch, true, index === 0 ).forEach( ( [ name, value ] ) => body.append( name, value ) );
					const response = await fetch( page.dataset.saveAllUrl, {
						method: 'POST',
						credentials: 'same-origin',
						body,
					} );
					if ( ! response.ok ) {
						throw new Error( response.status + ' ' + response.statusText );
					}
				}
			} catch ( error ) {
				isSaving = false;
				status.textContent = format( l10n.saveFailed, error.message );
				status.classList.add( 'is-error' );
				saveButton.disabled = false;
				discardButton.disabled = false;
				return;
			}
			changedForms.forEach( ( form ) => submittingForms.add( form ) );
			submitNatively( buildRequestEntries( batches[ batches.length - 1 ], false, batches.length === 1 ) );
		};

		const discard = () => {
			savableForms.forEach( ( form ) => {
				const snapshot = initialValues.get( form );
				getChangedSettings( form ).forEach( ( setting ) => {
					getFieldNames( setting ).forEach( ( name ) => {
						if ( snapshot.has( name ) ) {
							setFieldValues( form, name, snapshot.get( name ) );
						}
					} );
				} );
			} );
			update();
		};

		forms.forEach( ( form ) => {
			form.addEventListener( 'submit', ( event ) => {
				const invalidJSONFields = getInvalidJSONFields( form );
				if ( invalidJSONFields.length ) {
					event.preventDefault();
					goToInvalidJSONField( page, invalidJSONFields[ 0 ] );
					return;
				}
				/**
				 * options.php goes back to the referer, the URL the page
				 * was loaded with: point it at the tab shown now, as
				 * "Save all changes" does (eg: activating a license, from
				 * the Plugin Management tab)
				 */
				const referer = form.querySelector( 'input[name="_wp_http_referer"]' );
				if ( referer ) {
					const url = new URL( getRedirectURL() );
					referer.value = url.pathname + url.search;
				}
				submittingForms.add( form );
			} );
		} );
		page.addEventListener( 'input', update );
		page.addEventListener( 'change', update );
		page.addEventListener( 'gato:json-checked', update );
		window.addEventListener( 'beforeunload', ( event ) => {
			if ( isSaving || ! isDirty() ) {
				return;
			}
			event.preventDefault();
			event.returnValue = '';
		} );

		if ( canSaveAll ) {
			page.classList.add( 'has-save-all' );
			saveButton.addEventListener( 'click', saveAll );
			discardButton.addEventListener( 'click', discard );
		}

		/**
		 * Other scripts may still be changing the fields as the page
		 * loads (eg: sorting the options of a select), not the user
		 */
		const start = () => {
			takeSnapshot();
			update();
		};
		if ( document.readyState === 'complete' ) {
			start();
		} else {
			window.addEventListener( 'load', start );
		}
	}

	/**
	 * The side nav stays in view below the top of the page, which also
	 * stays in view (with the Save button) on wide screens
	 */
	function initStickyTop( page ) {
		const top = page.querySelector( '.gato-settings__top' );
		if ( ! top || ! window.ResizeObserver ) {
			return;
		}
		const update = () => {
			const height = getComputedStyle( top ).position === 'sticky' ? top.offsetHeight : 0;
			page.style.setProperty( '--gato-settings-top-height', height + 'px' );
		};
		new ResizeObserver( update ).observe( top );
		window.addEventListener( 'resize', update );
		update();
	}

	/**
	 * Show the permissions of one role or user at a time
	 */
	function initPermissions( page ) {
		const container = page.querySelector( '.gato-permissions' );
		if ( ! container ) {
			return;
		}
		const buttons = Array.from( container.querySelectorAll( '.gato-permissions__holders > button' ) );
		const getHolder = ( button ) => document.getElementById( button.getAttribute( 'aria-controls' ) );
		const activate = ( activeButton ) => buttons.forEach( ( button ) => {
			button.setAttribute( 'aria-pressed', button === activeButton ? 'true' : 'false' );
			getHolder( button ).hidden = button !== activeButton;
		} );
		buttons.forEach( ( button ) => {
			button.addEventListener( 'click', () => activate( button ) );
			getHolder( button ).addEventListener( 'change', () => {
				button.querySelector( '.gato-permissions__count' ).textContent = getHolder( button ).querySelectorAll( 'input:checked' ).length;
			} );
		} );
		activate( buttons.find( ( button ) => button.getAttribute( 'aria-pressed' ) === 'true' ) || buttons[ 0 ] );
	}

	function init() {
		const page = document.getElementById( 'gatographql-primary-settings' );
		if ( ! page ) {
			return;
		}
		page.classList.add( 'has-js' );
		page.querySelectorAll( '[data-js-only]' ).forEach( ( element ) => {
			element.hidden = false;
		} );
		initShowSettingsItems( page );
		initTags( page );
		initChecklists( page );
		initGrids( page );
		initPasswordToggles( page );
		initEntryEdits( page );
		initJSONFields( page );
		initButtonGroups( page );
		initDependencies( page );
		initSearch( page );
		initTabAddress( page );
		initSectionNav( page );
		initPermissions( page );
		const moreTabs = initMoreTabs( page );
		initSaveAll( page, moreTabs );
		initStickyTop( page );
		initEnterKey( page );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
