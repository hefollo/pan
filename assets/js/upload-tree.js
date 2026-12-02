/* 本地文件夹只映射成虚拟目录；先完整读取，失败时不把剩余文件摊平上传。 */
(function (window) {
  'use strict';
  function pathParts(path) {
    var parts = String(path).split('/');
    if (parts.some(function (p) { return !p || p === '.' || p === '..' || /[\\\x00]/.test(p); })) {
      throw new Error('无法读取目录路径，请重新选择文件夹');
    }
    return parts;
  }
  function collector(limits) {
    var files = [], directories = new Set();
    function directory(path) {
      var parts = pathParts(path);
      if (parts.length > limits.depthMax) throw new Error('文件夹层级超过限制（' + limits.depthMax + '层）');
      parts.forEach(function (p, i) { directories.add(parts.slice(0, i + 1).join('/')); });
      if (directories.size > limits.countMax) throw new Error('文件夹数量超过限制（' + limits.countMax + '个）');
    }
    function file(value, path) {
      pathParts(path);
      var parent = path.slice(0, path.lastIndexOf('/'));
      if (path.indexOf('/') !== -1) directory(parent);
      if (files.length >= 10000) throw new Error('单次最多读取10000个文件，请分批上传');
      files.push({ file: value, path: path });
    }
    return { file: file, directory: directory, result: function () {
      return { files: files, directories: Array.from(directories).sort(function (a, b) {
        return a.split('/').length - b.split('/').length;
      }) };
    } };
  }
  async function readEntry(entry, parent, out, depth) {
    if (depth > 11) throw new Error('文件夹层级超过限制');
    var path = parent ? parent + '/' + entry.name : entry.name;
    if (entry.isFile) {
      var file = await new Promise(function (resolve, reject) { entry.file(resolve, reject); });
      out.file(file, path);
    } else if (entry.isDirectory) {
      out.directory(path);
      var reader = entry.createReader();
      // Chromium每次最多返回100项；必须读到空批次，不能漏掉后面的文件。
      while (true) {
        var batch = await new Promise(function (resolve, reject) { reader.readEntries(resolve, reject); });
        if (!batch.length) break;
        for (var child of batch) await readEntry(child, path, out, depth + 1);
      }
    } else throw new Error('无法读取拖入的项目');
  }
  function collectTransfer(transfer, limits) {
    var out = collector(limits), roots = [];
    // DataTransfer在drop回调结束后会失效，异步读取之前先保存所有入口。
    if (transfer.items && transfer.items.length) {
      Array.from(transfer.items).forEach(function (item) {
        if (item.kind !== 'file') return;
        var entry = item.webkitGetAsEntry ? item.webkitGetAsEntry() : null;
        roots.push({ entry: entry, file: entry ? null : item.getAsFile() });
      });
    } else Array.from(transfer.files || []).forEach(function (file) { roots.push({ file: file }); });
    return (async function () {
      for (var root of roots) {
        if (root.entry) await readEntry(root.entry, '', out, 0);
        else if (root.file) out.file(root.file, root.file.name);
        else throw new Error('浏览器无法读取文件夹，请使用“选择文件夹”或更换浏览器');
      }
      return out.result();
    })();
  }
  function collectSelection(files, limits) {
    var out = collector(limits);
    Array.from(files || []).forEach(function (file) { out.file(file, file.webkitRelativePath || file.name); });
    return out.result();
  }
  async function prepareFolders(batch, target, enabled, request) {
    if (batch.directories.length && !enabled) throw new Error('当前账号未开放文件夹功能，不能上传文件夹；仍可选择单独文件上传');
    var destinations = new Map([['', target]]), tree = [];
    if (batch.directories.length) tree = (await request('folderTree', {})).folders;
    for (var path of batch.directories) {
      var split = path.lastIndexOf('/'), parent = split < 0 ? '' : path.slice(0, split);
      var name = split < 0 ? path : path.slice(split + 1), parentId = destinations.get(parent);
      var folder = tree.find(function (row) { return Number(row.parent_id) === parentId && row.name === name; });
      if (!folder) {
        var result = await request('folderCreate', { parent_id: parentId, name: name });
        folder = { id: Number(result.id), parent_id: parentId, name: name };
        tree.push(folder);
      }
      destinations.set(path, Number(folder.id));
    }
    return destinations;
  }
  window.PanUploadTree = { collectTransfer: collectTransfer, collectSelection: collectSelection, prepareFolders: prepareFolders };
})(window);
