const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const context = { window: {}, Map, Set };
vm.runInNewContext(fs.readFileSync(require.resolve('../assets/js/upload-tree.js'), 'utf8'), context);
const tree = context.window.PanUploadTree;
const limits = { depthMax: 10, countMax: 500 };
const fileEntry = name => ({ name, isFile: true, file: resolve => resolve({ name, size: 3 }) });
function directory(name, children) {
  return { name, isDirectory: true, createReader() {
    let offset = 0;
    return { readEntries(resolve) { const batch = children.slice(offset, offset + 100); offset += 100; resolve(batch); } };
  } };
}
test('reads every directory page and keeps nested files and empty folders', async () => {
  const root = directory('资料', [...Array.from({ length: 205 }, (_, n) => fileEntry(n + '.txt')), directory('子目录', [fileEntry('same.txt')]), directory('空目录', [])]);
  const batch = await tree.collectTransfer({ items: [{ kind: 'file', webkitGetAsEntry: () => root }] }, limits);
  assert.equal(batch.files.length, 206);
  assert.equal(batch.files[205].path, '资料/子目录/same.txt');
  assert.ok(batch.directories.includes('资料/空目录'));
});
test('captures all DataTransfer roots before awaiting file reads', async () => {
  let active = true;
  const items = ['a.txt', 'b.txt'].map(name => ({ kind: 'file', webkitGetAsEntry() { assert.equal(active, true); return fileEntry(name); } }));
  const pending = tree.collectTransfer({ items }, limits); active = false;
  assert.equal((await pending).files.length, 2);
});
test('folder picker keeps relative paths; multiple loose files stay at target root', () => {
  const batch = tree.collectSelection([{ name: 'a.txt', webkitRelativePath: '根/子/a.txt' }, { name: 'b.txt' }], limits);
  assert.equal(batch.files[0].path, '根/子/a.txt');
  assert.equal(batch.files[1].path, 'b.txt');
  assert.deepEqual(Array.from(batch.directories), ['根', '根/子']);
});
test('rejects bad paths and excessive trees before creating folders or uploading files', async () => {
  for (const path of ['../a.txt', 'root/../a.txt', '/a.txt', 'root//a.txt', 'root\\bad/a.txt']) {
    assert.throws(() => tree.collectSelection([{ name: 'a.txt', webkitRelativePath: path }], limits));
  }
  assert.throws(() => tree.collectSelection([{ name: 'a', webkitRelativePath: 'a/b/c.txt' }], { depthMax: 1, countMax: 500 }));
  assert.throws(() => tree.collectSelection([{ name: 'a', webkitRelativePath: 'a/b/c.txt' }], { depthMax: 10, countMax: 1 }));
  await assert.rejects(tree.collectTransfer({ items: [{ kind: 'file', getAsFile: () => null }] }, limits), /浏览器无法读取/);
  const broken = { name: 'bad', isDirectory: true, createReader: () => ({ readEntries: (ok, fail) => fail(new Error('read failed')) }) };
  await assert.rejects(tree.collectTransfer({ items: [{ kind: 'file', webkitGetAsEntry: () => broken }] }, limits), /read failed/);
});
test('folder permission failure makes zero network calls', async () => {
  let calls = 0;
  await assert.rejects(tree.prepareFolders({ directories: ['root'] }, 4, false, async () => { calls++; }), /未开放/);
  assert.equal(calls, 0);
});
test('reuses same-name folders under the correct parent and creates missing descendants', async () => {
  const calls = [];
  const destinations = await tree.prepareFolders({ directories: ['root', 'root/new', 'empty'] }, 7, true, async (act, data) => {
    calls.push([act, data]);
    if (act === 'folderTree') return { folders: [{ id: 9, parent_id: 7, name: 'root' }, { id: 99, parent_id: 8, name: 'empty' }] };
    return { id: data.name === 'new' ? 10 : 11 };
  });
  assert.equal(destinations.get(''), 7);
  assert.equal(destinations.get('root'), 9);
  assert.equal(destinations.get('root/new'), 10);
  assert.deepEqual(JSON.parse(JSON.stringify(calls.slice(1))), [['folderCreate', { parent_id: 9, name: 'new' }], ['folderCreate', { parent_id: 7, name: 'empty' }]]);
});
test('stops after directory creation fails instead of flattening into root', async () => {
  let calls = 0;
  await assert.rejects(tree.prepareFolders({ directories: ['a', 'a/b'] }, 6, true, async act => {
    calls++; if (act === 'folderTree') return { folders: [] }; throw new Error('limit reached');
  }), /limit reached/);
  assert.equal(calls, 2);
});
test('embedded upload factory leaves normal page mounting intact and snapshots each file destination', async () => {
  const instances = [];
  function Vue(config) {
    instances.push(config); Object.assign(this, config.data);
    for (const [key, value] of Object.entries(config.methods)) this[key] = value.bind(this);
    this.config = config;
  }
  const $ = () => ({ val() {} });
  const win = { PAN_UPLOAD_EMBEDDED: true };
  const sandbox = { window: win, Vue, $, upload_folder_id: 42, upload_max_filesize: 10, Date, Promise, console };
  vm.runInNewContext(fs.readFileSync(require.resolve('../assets/js/uploadnew.js'), 'utf8'), sandbox);
  assert.equal(instances.length, 0);
  const normal = win.createPanUploader(); assert.equal(normal.config.el, '#app'); assert.equal(typeof normal.config.mounted, 'function');
  const embedded = win.createPanUploader({ embedded: true }); assert.equal(embedded.config.el, undefined); assert.equal(embedded.config.mounted, undefined);
  assert.notEqual(embedded.input, normal.input);
  const seen = [];
  embedded.getFileHash = async () => 'abcd';
  embedded.preUpload = async ctx => { seen.push(ctx.folderId); return { code: 1, token: 'token' }; };
  embedded.buildFileLinks = () => ({ viewUrl: '/file', downloadUrl: '/down' });
  embedded.folderForFile = file => file.folder;
  await embedded.uploadSingle({ name: 'same.txt', size: 1, folder: 8 }, 1, 2);
  await embedded.uploadSingle({ name: 'same.txt', size: 1, folder: 19 }, 2, 2);
  assert.deepEqual(seen, [8, 19]);
  embedded.getFileHash = async () => { throw new Error('cannot read'); };
  await embedded.uploadFiles([{ name: 'broken.txt', size: 1, folder: 8 }]);
  assert.equal(embedded.batchQueue[0].status, 'error');
  assert.equal(embedded.isBlock, false);
});
