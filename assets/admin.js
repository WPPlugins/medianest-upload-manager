(function ($) {
  function escHtml(s) {
    return String(s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function bytesToSize(bytes) {
    if (!bytes && bytes !== 0) return "";
    const sizes = ["B", "KB", "MB", "GB", "TB"];
    if (bytes === 0) return "0 B";
    const i = Math.floor(Math.log(bytes) / Math.log(1024));
    const val = bytes / Math.pow(1024, i);
    return val.toFixed(val >= 10 || i === 0 ? 0 : 1) + " " + sizes[i];
  }

  function setStatus(text) {
    $("#mediupma-status").text(text || "");
  }

  function ajaxPost(action, data) {
    return $.ajax({
      url: MEDIUPMA.ajaxUrl,
      type: "POST",
      dataType: "json",
      data: Object.assign({ action: action, nonce: MEDIUPMA.nonce }, data || {}),
    });
  }

  function renderTreeNode(node) {
    if (node.type === "folder") {
      const $li = $('<li class="mediupma-node mediupma-folder" role="treeitem" aria-expanded="true"></li>');
      $li.append('<div class="mediupma-label"><span class="mediupma-icon">📁</span> ' + escHtml(node.name) + "</div>");
      const $ul = $('<ul class="mediupma-children" role="group"></ul>');
      (node.children || []).forEach(function (child) {
        $ul.append(renderTreeNode(child));
      });
      $li.append($ul);
      return $li;
    }

    const rel = node.relative || "";
    const $li = $('<li class="mediupma-node mediupma-file" role="treeitem"></li>');
    const meta = [];
    if (node.size != null) meta.push(bytesToSize(node.size));
    const $label = $('<div class="mediupma-label"></div>');
    $label.append('<span class="mediupma-icon">📄</span> ' + escHtml(node.name));
    if (meta.length) $label.append('<span class="mediupma-meta">(' + escHtml(meta.join(", ")) + ")</span>");
    const $btn = $('<button type="button" class="button button-small mediupma-import"></button>').text(
      MEDIUPMA.i18n.import
    );
    $btn.attr("data-relative", rel);
    $label.append($btn);
    $li.append($label);
    return $li;
  }

  function refreshTree() {
    setStatus(MEDIUPMA.i18n.refreshing);
    $("#mediupma-tree").addClass("is-loading");
    return ajaxPost("mediupma_list_tree", {})
      .done(function (resp) {
        if (!resp || !resp.success)
          throw new Error((resp && resp.data && resp.data.message) || MEDIUPMA.i18n.requestFailed);
        const tree = resp.data.tree || [];
        const $root = $('<ul class="mediupma-root" role="tree"></ul>');
        tree.forEach(function (node) {
          $root.append(renderTreeNode(node));
        });
        $("#mediupma-tree").empty().append($root);
        setStatus("");
      })
      .fail(function (xhr) {
        const msg =
          (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ||
          (xhr.responseJSON && xhr.responseJSON.message) ||
          MEDIUPMA.i18n.refreshFailed;
        setStatus(msg);
      })
      .always(function () {
        $("#mediupma-tree").removeClass("is-loading");
      });
  }

  function initUploader() {
    const $filelist = $("#mediupma-filelist");
    const $bar = $("#mediupma-progress-bar");

    const allowedExt = (MEDIUPMA.allowedExt || "jpg,jpeg,jpe,png,gif,webp,pdf").split(",");

    const uploader = new plupload.Uploader({
      browse_button: "mediupma-browse",
      url: MEDIUPMA.ajaxUrl,
      runtimes: "html5",
      chunk_size: "5mb",
      max_retries: 2,
      multipart: true,
      filters: {
        max_file_size: MEDIUPMA.maxUpload || 0,
        mime_types: [
          {
            title: "Images and PDF",
            extensions: MEDIUPMA.allowedExt || "jpg,jpeg,jpe,png,gif,webp,pdf",
          },
        ],
      },
      multipart_params: {
        action: "mediupma_upload_chunk",
        nonce: MEDIUPMA.nonce,
      },
    });

    uploader.init();

    uploader.bind("FilesAdded", function (up, files) {
      files.forEach(function (f) {
        const ext = (f.name || "").split(".").pop().toLowerCase();
        if (!ext || allowedExt.indexOf(ext) === -1) {
          up.removeFile(f);
          setStatus(MEDIUPMA.i18n.fileTypeNotAllowed);
          return;
        }
        $filelist.append(
          '<li id="' +
            escHtml(f.id) +
            '">' +
            escHtml(f.name) +
            ' <span class="mediupma-small">(' +
            escHtml(bytesToSize(f.size)) +
            ")</span>" +
            ' <span class="mediupma-file-progress">0%</span></li>'
        );
      });
      up.refresh();
    });

    uploader.bind("BeforeUpload", function (up, file) {
      const target = ($("#mediupma-target-path").val() || "").trim();
      up.setOption("multipart_params", {
        action: "mediupma_upload_chunk",
        nonce: MEDIUPMA.nonce,
        targetSubdir: target,
        name: file.name,
      });
      setStatus(MEDIUPMA.i18n.uploading);
    });

    uploader.bind("UploadProgress", function (up, file) {
      $bar.css("width", file.percent + "%");
      $("#" + file.id + " .mediupma-file-progress").text(file.percent + "%");
    });

    uploader.bind("Error", function (up, err) {
      let msg = (err && err.message) || MEDIUPMA.i18n.uploadError;
      try {
        const raw = err && (err.response || err.responseText);
        if (raw) {
          const resp = JSON.parse(raw);
          if (resp.data && resp.data.message) {
            msg = resp.data.message;
          }
        }
      } catch (e) {
        // Keep default message.
      }
      setStatus(msg);
      if (err && err.file && err.file.id) {
        $("#" + err.file.id + " .mediupma-file-progress").text("");
        $("#" + err.file.id).append(' <span class="mediupma-error">' + escHtml(msg) + "</span>");
      }
    });

    uploader.bind("FileUploaded", function (up, file, info) {
      try {
        const resp = JSON.parse(info.response || "{}");
        if (!resp.success) {
          const msg = (resp.data && resp.data.message) || MEDIUPMA.i18n.uploadError;
          $("#" + file.id).append(' <span class="mediupma-error">' + escHtml(msg) + "</span>");
          return;
        }
        $("#" + file.id).append(
          ' <span class="mediupma-success">' + escHtml(MEDIUPMA.i18n.uploadCompleteOk) + "</span>"
        );
      } catch (e) {
        $("#" + file.id).append(' <span class="mediupma-error">' + escHtml(MEDIUPMA.i18n.uploadError) + "</span>");
      }
    });

    uploader.bind("UploadComplete", function () {
      $bar.css("width", "0%");
      setStatus("");
      refreshTree();
    });

    $("#mediupma-start").on("click", function (e) {
      e.preventDefault();
      if (!uploader.files || uploader.files.length === 0) {
        setStatus(MEDIUPMA.i18n.noFilesSelected);
        return;
      }
      uploader.start();
    });
  }

  $(document).on("click", "#mediupma-refresh", function (e) {
    e.preventDefault();
    refreshTree();
  });

  $(document).on("click", ".mediupma-import", function (e) {
    e.preventDefault();
    const $btn = $(this);
    const rel = $btn.data("relative");
    if (!rel) return;

    $btn.prop("disabled", true).text(MEDIUPMA.i18n.importing);
    ajaxPost("mediupma_import_file", { relative: rel })
      .done(function (resp) {
        if (!resp || !resp.success)
          throw new Error((resp && resp.data && resp.data.message) || MEDIUPMA.i18n.requestFailed);
        $btn.text(MEDIUPMA.i18n.imported);
        if (resp.data && resp.data.editLink) {
          const $link = $("<a></a>", { href: resp.data.editLink }).text(MEDIUPMA.i18n.edit);
          $btn.after(document.createTextNode(" ")).after($link);
        }
      })
      .fail(function (xhr) {
        const msg =
          (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ||
          (xhr.responseJSON && xhr.responseJSON.message) ||
          MEDIUPMA.i18n.importError;
        $btn.prop("disabled", false).text(MEDIUPMA.i18n.import);
        setStatus(msg);
      });
  });

  $(function () {
    initUploader();
    refreshTree();
  });
})(jQuery);
