'use strict';
const fs=require('node:fs'),crypto=require('node:crypto');
const config=require('./anchors.json');
function verifyAnchors(source,items){
    const listStart=source.indexOf('function X5t(){'),tableStart=source.indexOf('function Q5t(',listStart),end=source.indexOf('const J5t=',tableStart);
    if(listStart<0||tableStart<=listStart||end<=tableStart)throw Error('native node list bounds missing');
    for(const item of items){
        const i=source.indexOf(item.anchor);
        if(i<0||source.indexOf(item.anchor,i+1)!==-1)throw Error('non-unique anchor: '+item.label);
        if(item.scope==='list'&&(i<listStart||i>=tableStart))throw Error('anchor outside list: '+item.label);
        if(item.scope==='table'&&(i<tableStart||i>=end))throw Error('anchor outside table: '+item.label);
    }
    return items.length;
}
if(process.argv.length!==3)throw Error('usage: node verify_anchors.cjs <locked-admin-bundle>');
const input=fs.readFileSync(process.argv[2]);
const hash=crypto.createHash('sha1').update('blob '+input.length+'\0').update(input).digest('hex');
if(hash!==config.upstream_blob)throw Error('locked upstream fingerprint mismatch');
console.log('PASS 006 anchors:',verifyAnchors(input.toString('utf8'),config.anchors));
