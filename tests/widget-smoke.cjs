const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const widget = path.join(root, 'resources', 'altcha.min.js');
const source = fs.readFileSync(widget, 'utf8');
const prefix = ';( function () {\n';
const suffix = '\n}() );\n';
if (!source.startsWith(prefix) || !source.endsWith(suffix)) {
	throw new Error('Widget ResourceLoader wrapper is missing');
}
new vm.Script(`const $ = 'another module';\n${source}`, { filename: widget });

const upstreamSource = source.slice(prefix.length, -suffix.length) + '\n';
const expected = 'fb841e8cf508e274fb4cfc8c895163db7dde8b828e8d6c95bf86797aa341defb';
const actual = crypto.createHash('sha256').update(upstreamSource).digest('hex');
if (actual !== expected) {
	throw new Error(`Upstream widget checksum mismatch: expected ${expected}, got ${actual}`);
}
if (!fs.existsSync(path.join(root, 'resources', 'ALTCHA-WIDGET-LICENSE.txt'))) {
	throw new Error('Widget license is missing');
}

console.log(`ALTCHA widget syntax, ResourceLoader wrapper, and upstream SHA-256 valid (${Buffer.byteLength(source)} bytes)`);
