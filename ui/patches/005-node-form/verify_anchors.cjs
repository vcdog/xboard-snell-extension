'use strict';
const fs=require('node:fs'),crypto=require('node:crypto');
const config=require('./anchors.json');
function verifyAnchors(source,items){
    const start=source.indexOf("function v5t(){"),end=source.indexOf("function b5t({column:e,title:t,options:n})",start);
    if(start<0||end<=start)throw Error("native node form bounds missing");
    for(const item of items){
        const i=source.indexOf(item.anchor);
        if(i<0||source.indexOf(item.anchor,i+1)!==-1)throw Error("non-unique anchor: "+item.label);
        if(item.scope==="form"&&(i<start||i+item.anchor.length>end))throw Error("anchor outside form: "+item.label);
    }
    return items.length;
}
if(process.argv.length!==3)throw Error('usage: node verify_anchors.cjs <locked-admin-bundle>');
const input=fs.readFileSync(process.argv[2]);
const hash=crypto.createHash('sha1').update('blob '+input.length+'\0').update(input).digest('hex');
if(hash!==config.upstream_blob)throw Error('locked upstream fingerprint mismatch');
console.log('PASS 005 anchors:',verifyAnchors(input.toString('utf8'),config.anchors));
