'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {xseProductBase,xsePositive,xseNext}=require('../files/public/snell-extension/product.js');
test('only same-origin native product API path',()=>{
    assert.equal(xseProductBase('/api/v2/xse-ci-admin/snell/product'),'/api/v2/xse-ci-admin/snell/product');
    for(const p of ['https://example.invalid/api/v2/a/snell/product','//example.invalid','/api/v2/../snell/product','/api/v2/a/snell/product?x=1'])
        assert.throws(()=>xseProductBase(p));
});
test('positive safe IDs and monotonic bounded pagination',()=>{
    assert.equal(xsePositive('12'),12);assert.equal(xseNext(12,11),12);assert.equal(xseNext(null,12),null);
    for(const v of [0,-1,'','NaN',1.2,Number.MAX_SAFE_INTEGER+1])assert.throws(()=>xsePositive(v));
    assert.throws(()=>xseNext(12,12));
});
