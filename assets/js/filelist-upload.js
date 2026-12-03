/* “我的文件”直接上传：复用uploadnew.js，外部文件拖入与站内拖动移动分别处理。 */
(function (window, $) {
  'use strict';
  var cfg = window.PAN_LIST_UPLOAD, tree = window.PanUploadTree;
  var $list = $('.uc-filelist');
  if (!$ || !cfg || !tree || $list.length !== 1) return;
  var busy = false, loading = null, panel = null, uploader = null;
  var $zone = $list.closest('.table-responsive');
  if (!$zone.length) $zone = $list;
  var $hint = $('<div class="pan-upload-drop" aria-hidden="true"></div>').appendTo(document.body).hide();
  if (window.FolioPageLife) {
    window.FolioPageLife.guard(function () { return !busy; });
    window.FolioPageLife.add(function () {
      $(document).off('.panUpload'); $(window).off('.panUpload'); $hint.remove();
      if (panel !== null && window.layer) layer.close(panel);
      if (uploader) uploader.$destroy();
    });
  }
  function external(transfer) { return transfer && Array.from(transfer.types || []).indexOf('Files') !== -1; }
  function hideHint() {
    $hint.hide(); $zone.removeClass('pan-upload-list-over');
    $list.find('.pan-upload-folder-over').removeClass('pan-upload-folder-over');
  }
  function dropTarget(element) {
    if (element !== $zone[0] && !$.contains($zone[0], element)) return null;
    var $row = $(element).closest('.fd-row');
    if (cfg.folders && $row.length && $row.closest('.uc-filelist')[0] === $list[0]) {
      var id = Number($row.attr('data-folder-id'));
      if (!Number.isInteger(id) || id <= 0) return null;
      return { id: id, name: $row.attr('data-name') || '此文件夹', row: $row };
    }
    return { id: window.PAN_FOLDER ? Number(window.PAN_FOLDER.current) : Number(cfg.current), name: '当前目录' };
  }
  $(document).on('dragenter.panUpload dragover.panUpload', function (e) {
    if (!external(e.originalEvent.dataTransfer)) return;
    // 区域外只阻止浏览器直接打开本地文件，不作为上传目标。
    e.preventDefault(); hideHint();
    var target = dropTarget(e.target);
    e.originalEvent.dataTransfer.dropEffect = busy || !target ? 'none' : 'copy';
    if (busy || !target) return;
    if (target.row) target.row.addClass('pan-upload-folder-over');
    else $zone.addClass('pan-upload-list-over');
    $hint.text('松开鼠标，上传到' + (target.row ? '“' + target.name + '”' : target.name)).css({
      left: Math.max(12, Math.min(e.originalEvent.clientX + 16, window.innerWidth - 332)),
      top: Math.max(12, Math.min(e.originalEvent.clientY + 16, window.innerHeight - 64))
    }).show();
  }).on('dragleave.panUpload', function (e) {
    if (!external(e.originalEvent.dataTransfer)) return;
    var related = e.originalEvent.relatedTarget;
    if (!related || (related !== $zone[0] && !$.contains($zone[0], related))) hideHint();
  }).on('drop.panUpload', function (e) {
    var transfer = e.originalEvent.dataTransfer;
    if (!external(transfer)) return;
    var target = dropTarget(e.target);
    e.preventDefault(); hideHint();
    if (!target) return;
    // 同步进入collectTransfer，保证文件夹句柄在drop事件内取出。
    start(function () { return tree.collectTransfer(transfer, cfg); }, target);
  });
  $(window).on('blur.panUpload', hideHint);
  function loadScript(url) {
    return new Promise(function (resolve, reject) {
      var script = document.createElement('script'); script.src = url;
      script.onload = resolve; script.onerror = function () { reject(new Error('上传组件加载失败，请稍后重试')); };
      document.head.appendChild(script);
    });
  }
  function loadUploader() {
    if (loading) return loading;
    loading = (async function () {
      if (!window.Vue) await loadScript('https://s4.zstatic.net/ajax/libs/vue/2.6.14/vue.min.js');
      if (!window.SparkMD5) await loadScript('https://s4.zstatic.net/ajax/libs/spark-md5/3.0.2/spark-md5.min.js');
      if (!window.createPanUploader) {
        window.PAN_UPLOAD_EMBEDDED = true;
        try { await loadScript('./assets/js/uploadnew.js?v=' + encodeURIComponent(cfg.version)); }
        finally { delete window.PAN_UPLOAD_EMBEDDED; }
      }
    })().catch(function (err) { loading = null; throw err; });
    return loading;
  }
  async function request(act, data, retried) {
    var result = await $.ajax({ url: './ajax.php?act=' + act, type: 'POST', dataType: 'json', data: $.extend({}, data, { csrf_token: cfg.csrf }) });
    if (result && result.msg === 'CSRF TOKEN ERROR' && !retried) {
      var token = await $.getJSON('./ajax.php?act=csrf_token'); cfg.csrf = token.csrf_token;
      return request(act, data, true);
    }
    if (!result || Number(result.code) !== 0) throw new Error(result && result.msg || '目录操作失败');
    return result;
  }
  function openPanel(target) {
    if (panel !== null) layer.close(panel);
    if (uploader) { uploader.$destroy(); uploader = null; }
    var $content = $('<div class="pan-upload-progress"><p class="pan-upload-target"></p><p class="pan-upload-status" role="status" aria-live="polite">正在读取文件与目录…</p><div class="pan-upload-mount"></div></div>').appendTo(document.body);
    $content.find('.pan-upload-target').text('上传到：' + target.name);
    var index = layer.open({ type: 1, title: '文件上传', skin: 'pan-list-upload-layer', shade: 0, offset: 'rb', area: [Math.min(620, window.innerWidth - 24) + 'px', 'auto'],
      content: $content, shadeClose: false, cancel: function () { if (busy) { layer.msg('上传尚未结束，请稍候'); return false; } },
      end: function () { $content.remove(); if (panel === index) panel = null; } });
    panel = index;
    return $content;
  }
  async function start(collect, destination) {
    if (busy) { layer.msg('当前上传尚未结束，请稍候再添加文件'); return; }
    if (cfg.forbid) { layer.alert('请先登录后上传文件'); return; }
    busy = true;
    // 上传期间允许浏览目录，但这一批始终使用拖入时的目标，避免文件落到后来浏览的目录。
    var target = destination.id;
    var $content = openPanel(destination), changed = false;
    try {
      var batch = await collect();
      if (!batch.files.length && !batch.directories.length) throw new Error('没有读取到文件，请重新拖入文件或文件夹');
      if (batch.directories.length && !cfg.folders) throw new Error('当前账号未开放文件夹功能，不能上传文件夹');
      await loadUploader();
      var token = await $.getJSON('./ajax.php?act=csrf_token'); cfg.csrf = token.csrf_token;
      $content.find('.pan-upload-status').text('正在准备目录…');
      changed = batch.directories.length > 0;
      var destinations = await tree.prepareFolders(batch, target, cfg.folders, request);
      if (!batch.files.length) { $content.find('.pan-upload-status').text('空文件夹已保存，无文件需要上传'); return; }
      var folders = new Map(), labels = new Map();
      batch.files.forEach(function (item) {
        var split = item.path.lastIndexOf('/');
        folders.set(item.file, destinations.get(split < 0 ? '' : item.path.slice(0, split)));
        labels.set(item.file, item.path);
      });
      var $mount = $content.find('.pan-upload-mount');
      $mount.html('<ul class="pan-upload-queue"><li v-for="item in batchQueue" :key="item.id"><span class="pan-upload-name" v-text="item.name"></span><span v-text="queueStatusText(item.status)"></span><progress :value="item.progress" max="100" :aria-label="item.name + \'上传进度\'"></progress><small v-text="item.msg"></small></li></ul>');
      uploader = window.createPanUploader({ embedded: true, el: $mount[0] });
      uploader.maxFileSize = cfg.maxSize; uploader.input.csrf_token = cfg.csrf; uploader.input.show = cfg.show;
      uploader.folderForFile = function (file) { return folders.get(file); };
      uploader.fileLabel = function (file) { return labels.get(file); };
      // 同内容文件可以属于不同目录，串行文件避免服务端同hash在途状态互相冲突；单文件分片仍并发。
      uploader.uploadConcurrency = 1;
      $content.find('.pan-upload-status').text('正在上传，完成后会自动刷新文件列表'); changed = true;
      await uploader.uploadFiles(batch.files.map(function (item) { return item.file; }));
      var ok = uploader.batchQueue.filter(function (item) { return item.status === 'success'; }).length;
      $content.find('.pan-upload-status').text('上传结束：成功 ' + ok + ' 个，失败 ' + (batch.files.length - ok) + ' 个');
    } catch (err) {
      $content.find('.pan-upload-status').text(err.message || '读取或上传失败，请重试');
    } finally {
      busy = false;
      if (changed && window.PanList) (window.PanList.refreshAfterUpload || window.PanList.refresh)();
    }
  }
})(window, window.jQuery);
