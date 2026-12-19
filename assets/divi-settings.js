/* global adfDiviSettings */
( function () {
	'use strict';
	const hooks = window.vendor?.wp?.hooks;
	if ( ! hooks || ! window.adfDiviSettings ) {
		return;
	}
	const { attribute, labels } = adfDiviSettings;
	const notify = attribute.settings.advanced.notificationTemplate.item;
	const options = notify.component.props.options;
	const ns = 'advanced-divi-forms/settings';
	let split = false;

	// Divi registers groups before attributes. Fall back to the original Email
	// group if a different builder version does not expose composite groups.
	hooks.addFilter( 'divi.moduleLibrary.moduleSettings.groups.divi.contact-form', ns, function ( groups ) {
		const email = groups.contentEmail;
		split = email?.component?.name === 'divi/composite' && Number.isFinite( email.priority );
		if ( ! split ) {
			return groups;
		}
		const group = ( groupName, groupLabel, offset ) => ( {
			panel: 'content', groupName, multiElements: true, priority: email.priority + offset,
			component: { name: 'divi/composite', props: { groupLabel } },
		} );
		return {
			...groups,
			contentEmail: { ...email, component: { ...email.component,
				props: { ...email.component.props, groupLabel: labels.notification },
			} },
			adfConfirmation: group( 'adfConfirmation', labels.confirmation, 1 ),
			adfStorage: group( 'adfStorage', labels.storage, 2 ),
		};
	} );

	hooks.addFilter( 'divi.moduleLibrary.moduleAttributes.divi.contact-form', ns, function ( attributes ) {
		const advanced = { ...attribute.settings.advanced };
		function place( key, groupSlug, priority ) {
			const field = advanced[ key ];
			advanced[ key ] = { ...field, item: { ...field.item, groupSlug, priority } };
		}
		// The native receiver and message pattern have priorities 5 and 10.
		place( 'notificationTemplate', 'contentEmail', 6 );
		if ( split ) {
			place( 'confirmationTemplate', 'adfConfirmation', 5 );
			place( 'confirmationEmailField', 'adfConfirmation', 10 );
			place( 'storeSubmissions', 'adfStorage', 5 );
		}
		return { ...attributes, adf: { ...attribute, settings: { ...attribute.settings, advanced } } };
	} );

	// Use Divi's reactive visibility callback, not DOM changes or a write to
	// email.innerContent. An unavailable template falls back to native delivery.
	hooks.addFilter( 'divi.module.options.composite.group.fields', ns, function ( fields ) {
		if ( ! Object.values( fields ).some( field => field?.attrName === notify.attrName ) ) {
			return fields;
		}
		const key = Object.keys( fields ).find( name => fields[ name ]?.attrName === 'email.innerContent' );
		if ( ! key ) {
			return fields;
		}
		const pattern = fields[ key ];
		function visible( params ) {
			const id = params.attrs?.adf?.advanced?.notificationTemplate?.desktop?.value;
			if ( Number( id ) > 0 && Object.prototype.hasOwnProperty.call( options, id ) ) {
				return false;
			}
			return typeof pattern.visible === 'function' ? pattern.visible( params ) : pattern.visible !== false;
		}
		return { ...fields, [ key ]: { ...pattern, visible } };
	} );
}() );
