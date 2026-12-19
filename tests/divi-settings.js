'use strict';
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const vm = require( 'node:vm' );
const source = fs.readFileSync( 'assets/divi-settings.js', 'utf8' );
const filters = {};
const item = ( attrName, priority ) => ( { groupSlug: 'contentEmail', attrName, priority } );
const advanced = {};
for ( const key of [ 'notificationTemplate', 'confirmationTemplate', 'confirmationEmailField', 'storeSubmissions' ] ) {
	advanced[ key ] = { item: item( 'adf.advanced.' + key, 20 ) };
}
advanced.notificationTemplate.item.component = { props: { options: { 0: {}, 543: {} } } };
const attribute = { type: 'object', settings: { advanced } };
const adfDiviSettings = { attribute, labels: { notification: 'Team', confirmation: 'Visitor', storage: 'Storage' } };
const hooks = { addFilter( name, namespace, callback ) { filters[ name ] = callback; } };
vm.runInNewContext( source, { window: { vendor: { wp: { hooks } }, adfDiviSettings }, adfDiviSettings } );
vm.runInNewContext( source, { window: {} } );
const apply = filters[ 'divi.moduleLibrary.moduleAttributes.divi.contact-form' ];
const groups = filters[ 'divi.moduleLibrary.moduleSettings.groups.divi.contact-form' ];
const fields = filters[ 'divi.module.options.composite.group.fields' ];
const native = { contentEmail: { panel: 'content', priority: 15, component: { name: 'divi/composite', props: { groupLabel: 'Email' } } } };
const result = groups( native );
assert.equal( result.contentEmail.component.props.groupLabel, 'Team' );
assert.equal( native.contentEmail.component.props.groupLabel, 'Email' );
const original = { email: { settings: { advanced: { receiver: { item: item( 'email.advanced.receiver', 5 ) } }, innerContent: { item: item( 'email.innerContent', 10 ) } } } };
const mapped = apply( original ).adf.settings.advanced;
assert.equal( original.adf, undefined );
assert.equal( mapped.notificationTemplate.item.groupSlug, 'contentEmail' );
assert.ok( mapped.notificationTemplate.item.priority > 5 && mapped.notificationTemplate.item.priority < 10 );
assert.equal( result[ mapped.confirmationTemplate.item.groupSlug ].component.props.groupLabel, 'Visitor' );
assert.equal( mapped.confirmationTemplate.item.groupSlug, mapped.confirmationEmailField.item.groupSlug );
assert.equal( result[ mapped.storeSubmissions.item.groupSlug ].component.props.groupLabel, 'Storage' );
const pattern = original.email.settings.innerContent.item;
const unrelated = { pattern };
assert.equal( fields( unrelated ), unrelated );
const input = { pattern, notify: mapped.notificationTemplate.item };
const filtered = fields( input );
assert.equal( pattern.visible, undefined );
const attrs = { email: { innerContent: { desktop: { value: '%%message%%' } } }, adf: { advanced: { notificationTemplate: { desktop: {} } } } };
for ( const [ value, expected ] of [ [ undefined, true ], [ '543', false ], [ 543, false ], [ '0', true ], [ 0, true ], [ '999', true ] ] ) {
	attrs.adf.advanced.notificationTemplate.desktop.value = value;
	assert.equal( filtered.pattern.visible( { attrs } ), expected );
	assert.equal( attrs.email.innerContent.desktop.value, '%%message%%' );
}
assert.equal( fields( { ...input, pattern: { ...pattern, visible: () => false } } ).pattern.visible( { attrs } ), false );
assert.equal( advanced.confirmationTemplate.item.groupSlug, 'contentEmail' );
console.log( 'Divi Visual Builder settings tests passed.' );
