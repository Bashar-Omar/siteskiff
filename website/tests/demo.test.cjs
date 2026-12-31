'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const {initial, total, change, comparison, resume} = require('../assets/demo-model.js');
const run = (s,...events) => events.reduce((st,e) =>
  Array.isArray(e) ? change(st,...e) : change(st,e), s);
const finish = ['tick',100];
const packed = run(initial(),'pack',finish);
const paired = run(packed,'pair','approve');
const delivered = change(paired,...finish);

test('required database and at least one file group', () => {
  assert.deepEqual(total(initial()), {files:3456, mb:1708});
  const empty = run(initial(),['toggle','plugins'],['toggle','uploads'],['toggle','database']);
  assert.deepEqual(total(empty), {files:0,mb:156});
  assert.equal(change(empty,'pack').phase,'choose');
  assert.deepEqual(total(change(empty,'toggle','themes')), {files:340,mb:252});
});
test('transfer needs an explicit pairing approval and can be revoked', () => {
  assert.equal(run(packed,'approve','upload',finish).phase,'connect');
  assert.equal(run(packed,'pair',finish).phase,'pair');
  assert.equal(paired.phase,'sending');
  assert.equal(run(paired,'interrupt','revoke',finish).phase,'connect');
  assert.equal(delivered.phase,'inspect');
});
test('interruption, pause and page reload retain the checkpoint', () => {
  const stopped = run(paired,['tick',35],'interrupt',finish);
  assert.equal(stopped.progress,35);
  const reloaded = resume(JSON.parse(JSON.stringify(stopped)));
  assert.equal(reloaded.issue,'interrupted');
  assert.equal(run(reloaded,'resume',['tick',20],'pause','pause',finish).progress,55);
  assert.equal(run(reloaded,'resume',finish).phase,'inspect');
  assert.deepEqual(run(stopped,'reset'),initial());
});
test('manual transfer without uploads restricts scope to content', () => {
  const s = run(initial(),['toggle','uploads'],'pack',finish,['route','manual'],
    'pair','upload','revoke',finish,['scope','images'],'prepare');
  assert.deepEqual(s.plan,{tables:8,images:0,urls:38});
  assert.equal(s.scope,'content');
  assert.equal(comparison(s).after.images,comparison(s).before.images);
});
test('restore plan cannot approve itself or accept saved confirmation', () => {
  const plan = run(delivered,'prepare');
  assert.equal(run(plan,'apply',finish).phase,'review');
  const saved = resume({...plan,confirmed:true,plan:{tables:999},groups:['uploads','secret']});
  assert.equal(saved.plan.tables,8);
  assert.deepEqual(saved.groups,['uploads']);
  assert.equal(run(saved,'apply').phase,'review');
  assert.equal(run(plan,'confirm','fault','apply').phase,'review');
  assert.equal(run(plan,'confirm','back','prepare','apply').phase,'review');
});
test('image restore keeps users and content, rollback returns original data', () => {
  const s = run(delivered,['scope','images'],'prepare','confirm','apply',finish);
  assert.equal(s.phase,'done');
  const {before,after} = comparison(s);
  assert.deepEqual(after,{...before,images:630});
  const rolled = run(s,'undo',finish);
  assert.equal(rolled.phase,'reverted');
  assert.deepEqual(comparison(rolled).after,before);
});
test('failed health check requires recovery and a new review', () => {
  const undoing = run(delivered,'prepare','fault','confirm','apply',finish);
  assert.equal(undoing.phase,'undoing');
  const recovered = run(undoing,finish);
  assert.equal(recovered.phase,'reverted');
  assert.equal(run(recovered,'retry','prepare','apply').phase,'review');
  assert.equal(run(recovered,'retry','prepare','confirm','apply',finish).phase,'done');
});
