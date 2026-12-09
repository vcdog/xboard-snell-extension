'use strict';
const fs=require('node:fs'),crypto=require('node:crypto');
const config=require('../006-node-list/anchors.json');
if(process.argv.length!==3)throw Error('usage: node verify_anchors.cjs <locked-admin-bundle>');
const input=fs.readFileSync(process.argv[2]);
const hash=crypto.createHash('sha1').update('blob '+input.length+'\0').update(input).digest('hex');
if(hash!==config.upstream_blob)throw Error('locked upstream fingerprint mismatch');
console.log('PASS 007 dependency anchor fingerprint:',hash);
