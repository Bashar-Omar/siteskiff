/* Local rehearsal. Only fixed fictional data and explicit decisions enter the model. */
'use strict';

const SkiffDemo = (() => {
  const parts = Object.freeze({
    uploads: {mb: 1240, files: 816},
    database: {mb: 156, tables: 12},
    plugins: {mb: 312, files: 2640},
    themes: {mb: 96, files: 340}
  });
  const optional = ['uploads', 'plugins', 'themes'];
  const initial = () => ({
    phase: 'choose', groups: ['uploads', 'plugins'], route: 'direct',
    scope: 'both', progress: 0, paused: false, fault: false, issue: '',
    confirmed: false, plan: null
  });
  const active = ['packing', 'sending', 'applying', 'undoing'];
  const transitions = {packing: 'connect', sending: 'inspect', applying: 'done', undoing: 'reverted'};
  const keys = state => Object.keys(parts).filter(k => k === 'database' || state.groups.includes(k));
  function total(state) {
    return keys(state).reduce((a,k) => ({
      files: a.files + (parts[k].files || 0), mb: a.mb + parts[k].mb
    }), {files: 0, mb: 0});
  }
  function scopes(s) {
    return s.groups.includes('uploads') ? ['both', 'content', 'images'] : ['content'];
  }
  function plan(s) {
    if (!scopes(s).includes(s.scope)) throw Error('scope');
    // The example has 816 uploads, of which 630 are eligible dated images.
    return {tables: s.scope === 'images' ? 0 : 8, images: s.scope === 'content' ? 0 : 630,
            urls: s.scope === 'images' ? 0 : 38};
  }
  // Synthetic destination and source records. Derive every preview from the same plan.
  function comparison(s) {
    const before = {posts: 19, images: 84, users: 4, slug: '/welcome'};
    const selection = s.plan || plan(s);
    const after = {...before};
    if (selection.tables) Object.assign(after, {posts: 126, slug: '/journal'});
    if (selection.images) after.images = selection.images;
    return {before, after: s.phase === 'reverted' ? {...before} : after};
  }
  function start(s, phase) {
    return {...s, phase, progress: 0, paused: false, issue: '', confirmed: false};
  }
  function change(s, action, value) {
    const phase = s.phase;
    if (action === 'reset') return initial();
    if (active.includes(phase)) {
      if (action === 'pause') return {...s, paused: true};
      if (action === 'interrupt' && phase === 'sending' && !s.paused)
        return {...s, paused: true, issue: 'interrupted'};
      if (action === 'resume') return {...s, paused: false, issue: ''};
      if (action === 'revoke' && phase === 'sending' && s.route === 'direct') return start(s, 'connect');
      if (action !== 'tick' || s.paused || !Number.isFinite(value) || value <= 0) return s;
      const progress = Math.min(100, s.progress + value);
      if (progress < 100) return {...s, progress};
      if (phase === 'applying' && s.fault) return start(s, 'undoing');
      return {...s, phase: transitions[phase], issue: '', progress: 100};
    }
    if (phase === 'choose') {
      if (action === 'toggle' && optional.includes(value)) {
        const groups = optional.filter(k => (k === value) !== s.groups.includes(k));
        return {...s, groups, scope: groups.includes('uploads') ? 'both' : 'content'};
      }
      if (action === 'pack' && s.groups.length) return start(s, 'packing');
    }
    if (phase === 'connect') {
      if (action === 'route' && ['direct','manual'].includes(value))
        return {...s, route: value};
      if (action === 'back') return {...initial(), groups: s.groups, scope: s.scope};
      if (action === 'pair' && s.route === 'direct') return start(s, 'pair');
      if (action === 'upload' && s.route === 'manual') return start(s, 'sending');
    }
    if (phase === 'pair') {
      if (action === 'back') return start(s,'connect');
      if (action === 'approve') return start(s,'sending');
    }
    if (phase === 'inspect') {
      if (action === 'scope' && scopes(s).includes(value)) return {...s, scope: value};
      if (action === 'prepare') return {...start(s,'review'), plan: plan(s)};
    }
    if (phase === 'review') {
      if (action === 'back') return {...start(s,'inspect'), plan:null, fault:false};
      if (action === 'fault') return {...s, fault: !s.fault, confirmed:false};
      if (action === 'confirm') return {...s, confirmed: !s.confirmed};
      if (action === 'apply' && s.confirmed && s.plan) return start(s,'applying');
    }
    if (phase === 'done' && action === 'undo') return start(s,'undoing');
    if (phase === 'reverted' && action === 'retry')
      return {...start(s,'inspect'), plan:null, fault:false};
    return s;
  }

  // Restore only allowlisted fields. Human confirmation never survives page changes.
  function resume(raw) {
    const s = initial();
    if (!raw || ![...active,'choose','connect','pair','inspect','review','done','reverted'].includes(raw.phase)
        || !Array.isArray(raw.groups)) return s;
    s.groups = optional.filter(k => raw.groups.includes(k));
    if (!s.groups.length && raw.phase !== 'choose') return initial();
    s.phase = raw.phase;
    s.route = raw.route === 'manual' && raw.phase !== 'pair' ? 'manual' : 'direct';
    s.scope = scopes(s).includes(raw.scope) ? raw.scope : scopes(s)[0];
    if (['review','applying','done','undoing','reverted'].includes(s.phase)) {
      s.fault = raw.fault === true;
      s.plan = plan(s);
    }
    if (active.includes(s.phase)) {
      s.paused = true;
      s.progress = Number.isFinite(raw.progress) ? Math.max(0, Math.min(99,raw.progress)) : 0;
      s.issue = raw.issue === 'interrupted' ? 'interrupted' : 'reload';
    }
    return s;
  }
  return {initial, parts, keys, total, scopes, comparison, active, change, resume};
})();
if (typeof module !== 'undefined') module.exports = SkiffDemo;
