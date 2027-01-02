'use strict';

// Test the shipped browser loop with a virtual clock and a synthetic local endpoint.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const source = require('node:fs').readFileSync(require.resolve('../siteskiff/peer.js'), 'utf8');

async function exercise({paced, pause, refused}) {
	const item = () => ({dataset:{}, value:'', setAttribute() {}});
	const controls = Object.fromEntries(['issue','claim','approve','pull','revoke','cancel','status'].map(k => [k,{...item(),dataset:{op:k}}]));
	const nodes = Object.fromEntries(['error','share','copy','copied','output','target','source','connect','offer','progress','pause','pace','pace-label','announce','code'].map(k => ['ssp-'+k,item()]));
	const waits = [];
	let pulls = 0;
	nodes.ssp = {...item(), open:true, contains:()=>false,
		querySelectorAll:() => Object.values(controls),
		querySelector:selector => controls[selector.split('"')[1]]};
	nodes['ssp-pace'].checked = paced;
	const target = {phase:'pending', size:10, received:0, id:'sample', fingerprint:'example'};
	const respond = (data,success=true) => ({json:async()=>({success,data})});
	vm.runInNewContext(source, {
		document:{getElementById:key=>nodes[key]}, window:{ajaxurl:'fixture',addEventListener() {}}, URLSearchParams,
		setTimeout(done,ms) {
			waits.push(ms);
			if (pause) nodes['ssp-pause'].onclick();
			done();
		},
		async fetch(url,{body}) {
			if (body.get('command') === 'status') return respond({source:{phase:'empty'},target});
			assert.equal(body.get('command'),'pull');
			pulls++;
			if (refused) return respond('blocked',false);
			if (pulls > 2) throw new Error('extra batch');
			return respond({...target,phase:pulls===1?'pulling':'delivered',received:pulls*5,closed:pulls===2});
		}
	});
	await controls.status.onclick();
	assert.equal(nodes['ssp-pace-label'].hidden,false);
	await controls.pull.onclick();
	return {pulls,waits};
}

test('normal pull has no extra delay',async()=>assert.deepEqual(await exercise({}),{pulls:2,waits:[]}));
test('paced transfer waits once between two batches',async()=>assert.deepEqual(await exercise({paced:true}),{pulls:2,waits:[3000]}));
test('pause during the wait sends no further requests',async()=>assert.deepEqual(await exercise({paced:true,pause:true}),{pulls:1,waits:[3000]}));
test('an explicit refusal stops even in paced mode',async()=>assert.deepEqual(await exercise({paced:true,refused:true}),{pulls:1,waits:[]}));
