const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const wrapper = path.join(root, 'resources', 'ext.altcha.js');
const source = fs.readFileSync(wrapper, 'utf8');
new vm.Script(`const $ = 'another module';\n${source}`, { filename: wrapper });
for (const forbidden of ['fetch(', 'XMLHttpRequest', 'sendBeacon', 'http://', 'https://']) {
	if (source.includes(forbidden)) {
		throw new Error(`Unexpected external runtime capability in telemetry wrapper: ${forbidden}`);
	}
}
console.log('ALTCHA telemetry wrapper syntax and local-only checks valid');
