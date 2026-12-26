(function ($) {
  "use strict";

  var treeData = [];
  var uploaderInstance = null;
  var isPaused = false;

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
    var sizes = ["B", "KB", "MB", "GB", "TB"];
    if (bytes === 0) return "0 B";
    var i = Math.floor(Math.log(bytes) / Math.log(1024));
    var val = bytes / Math.pow(1024, i);
    return val.toFixed(val >= 10 || i === 0 ? 0 : 1) + " " + sizes[i];
  }

  function setStatus(text) {
    $("#mediupma-status").text(text || "");
  }

  function copyToClipboard(text) {
    if (!text) {
      return Promise.reject(new Error("empty"));
    }

    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }

    return new Promise(function (resolve, reject) {
      var textarea = document.createElement("textarea");
      textarea.value = text;
      textarea.setAttribute("readonly", "");
      textarea.style.position = "fixed";
      textarea.style.left = "-9999px";
      textarea.style.top = "0";
      document.body.appendChild(textarea);
      textarea.select();
      textarea.setSelectionRange(0, text.length);

      try {
        var ok = document.execCommand("copy");
        document.body.removeChild(textarea);
        if (ok) {
          resolve();
        } else {
          reject(new Error("copy failed"));
        }
      } catch (err) {
        document.body.removeChild(textarea);
        reject(err);
      }
    });
  }

  function flashCopyButton($btn) {
    $btn.text(MEDIUPMA.i18n.copied);
    setTimeout(function () {
      $btn.text(MEDIUPMA.i18n.copyUrl);
    }, 1500);
  }

  function ajaxPost(action, data) {
    return $.ajax({
      url: MEDIUPMA.ajaxUrl,
      type: "POST",
      dataType: "json",
      data: Object.assign({ action: action, nonce: MEDIUPMA.nonce }, data || {}),
    });
  }

  function matchesFilter(node) {
    var query = ($("#mediupma-search").val() || "").toLowerCase().trim();
    var filter = $("#mediupma-filter").val() || "all";

    if (node.type === "folder") {
      return true;
    }

    if (query && node.name.toLowerCase().indexOf(query) === -1) {
      return false;
    }

    var mime = node.mime || "";
    if (filter === "image" && mime.indexOf("image/") !== 0) return false;
    if (filter === "pdf" && mime !== "application/pdf") return false;
    if (filter === "media" && mime.indexOf("video/") !== 0 && mime.indexOf("audio/") !== 0) return false;

    return true;
  }

  function renderFileActions(node) {
    var $actions = $('<span class="mediupma-file-actions"></span>');
    var rel = node.relative || "";

    if (MEDIUPMA.canImport) {
      var importLabel = node.imported ? MEDIUPMA.i18n.alreadyImported : MEDIUPMA.i18n.import;
      var $importBtn = $('<button type="button" class="button button-small mediupma-import"></button>')
        .text(importLabel)
        .attr("data-relative", rel);
      if (node.imported) {
        $importBtn.prop("disabled", true);
        if (node.editLink) {
          $actions.append($importBtn).append(" ");
          $actions.append($('<a></a>', { href: node.editLink, target: "_blank" }).text(MEDIUPMA.i18n.edit));
          return $actions;
        }
      }
      $actions.append($importBtn);
    }

    if (node.url) {
      $actions.append(" ");
      $actions.append(
        $('<button type="button" class="button button-small mediupma-preview"></button>')
          .text(MEDIUPMA.i18n.preview)
          .attr("data-url", node.url)
          .attr("data-mime", node.mime || "")
          .attr("data-name", node.name || "")
      );
      $actions.append(" ");
      $actions.append(
        $('<button type="button" class="button button-small mediupma-copy-url"></button>')
          .text(MEDIUPMA.i18n.copyUrl)
          .attr("data-url", node.url)
      );
    }

    if (MEDIUPMA.canDelete) {
      $actions.append(" ");
      $actions.append(
        $('<button type="button" class="button button-small mediupma-delete"></button>')
          .text(MEDIUPMA.i18n.delete)
          .attr("data-relative", rel)
      );
      $actions.append(" ");
      $actions.append(
        $('<button type="button" class="button button-small mediupma-rename"></button>')
          .text(MEDIUPMA.i18n.rename)
          .attr("data-relative", rel)
          .attr("data-name", node.name || "")
      );
      $actions.append(" ");
      $actions.append(
        $('<button type="button" class="button button-small mediupma-move"></button>')
          .text(MEDIUPMA.i18n.move)
          .attr("data-relative", rel)
      );
    }

    return $actions;
  }

  function renderTreeNode(node) {
    if (node.type === "folder") {
      var $li = $('<li class="mediupma-node mediupma-folder" role="treeitem" aria-expanded="true"></li>');
      var $label = $('<div class="mediupma-label"></div>');
      $label.append('<span class="mediupma-icon">📁</span> ' + escHtml(node.name));

      if (MEDIUPMA.canImport && node.relative) {
        $label.append(" ");
        $label.append(
          $('<button type="button" class="button button-small mediupma-import-folder"></button>')
            .text(MEDIUPMA.i18n.importFolder)
            .attr("data-relative", node.relative)
        );
      }

      if (MEDIUPMA.canDelete && node.relative) {
        $label.append(" ");
        $label.append(
          $('<button type="button" class="button button-small mediupma-delete"></button>')
            .text(MEDIUPMA.i18n.delete)
            .attr("data-relative", node.relative)
        );
      }

      $li.append($label);
      var $ul = $('<ul class="mediupma-children" role="group"></ul>');
      (node.children || []).forEach(function (child) {
        var rendered = renderTreeNode(child);
        if (rendered) $ul.append(rendered);
      });
      if ($ul.children().length) {
        $li.append($ul);
        return $li;
      }
      return null;
    }

    if (!matchesFilter(node)) {
      return null;
    }

    var rel = node.relative || "";
    var $fileLi = $('<li class="mediupma-node mediupma-file" role="treeitem"></li>');
    var $fileLabel = $('<div class="mediupma-label"></div>');

    if (MEDIUPMA.canImport) {
      $fileLabel.append(
        $('<input type="checkbox" class="mediupma-file-check" />').attr("data-relative", rel).prop("disabled", !!node.imported)
      );
    }

    $fileLabel.append('<span class="mediupma-icon">📄</span> ' + escHtml(node.name));
    var meta = [];
    if (node.size != null) meta.push(bytesToSize(node.size));
    if (node.imported) meta.push(MEDIUPMA.i18n.imported);
    if (meta.length) {
      $fileLabel.append('<span class="mediupma-meta">(' + escHtml(meta.join(", ")) + ")</span>");
    }

    $fileLabel.append(renderFileActions(node));
    $fileLi.append($fileLabel);
    return $fileLi;
  }

  function renderTree(tree) {
    var $root = $('<ul class="mediupma-root" role="tree"></ul>');
    tree.forEach(function (node) {
      var rendered = renderTreeNode(node);
      if (rendered) $root.append(rendered);
    });
    $("#mediupma-tree").empty().append($root);
  }

  function refreshTree() {
    setStatus(MEDIUPMA.i18n.refreshing);
    $("#mediupma-tree").addClass("is-loading");
    return ajaxPost("mediupma_list_tree", {})
      .done(function (resp) {
        if (!resp || !resp.success) {
          throw new Error((resp && resp.data && resp.data.message) || MEDIUPMA.i18n.requestFailed);
        }
        treeData = resp.data.tree || [];
        renderTree(treeData);
        setStatus("");
      })
      .fail(function (xhr) {
        var msg =
          (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ||
          MEDIUPMA.i18n.refreshFailed;
        setStatus(msg);
      })
      .always(function () {
        $("#mediupma-tree").removeClass("is-loading");
      });
  }

  function getSelectedRelatives() {
    var relatives = [];
    $(".mediupma-file-check:checked").each(function () {
      var rel = $(this).data("relative");
      if (rel) relatives.push(rel);
    });
    return relatives;
  }

  function showPreview(url, mime, name) {
    var $body = $("#mediupma-preview-body").empty();
    if ((mime || "").indexOf("image/") === 0) {
      $body.append($("<img>", { src: url, alt: name || "" }));
    } else if (mime === "application/pdf") {
      $body.append($("<iframe>", { src: url, title: name || "PDF" }));
    } else {
      $body.append($("<p></p>").text(url));
      $body.append($('<a target="_blank" rel="noopener"></a>', { href: url }).text(name || url));
    }
    $("#mediupma-preview-modal").prop("hidden", false);
  }

  function hidePreview() {
    $("#mediupma-preview-modal").prop("hidden", true);
    $("#mediupma-preview-body").empty();
  }

  function initUploader() {
    var $filelist = $("#mediupma-filelist");
    var $bar = $("#mediupma-progress-bar");
    var allowedExt = (MEDIUPMA.allowedExt || "").split(",").filter(Boolean);

    uploaderInstance = new plupload.Uploader({
      browse_button: "mediupma-browse",
      url: MEDIUPMA.ajaxUrl,
      runtimes: "html5",
      chunk_size: MEDIUPMA.chunkSize || "5mb",
      max_retries: 2,
      multipart: true,
      filters: {
        max_file_size: MEDIUPMA.maxUpload || 0,
        mime_types: [{ title: "Allowed files", extensions: MEDIUPMA.allowedExt || "jpg,png,pdf" }],
      },
      multipart_params: {
        action: "mediupma_upload_chunk",
        nonce: MEDIUPMA.nonce,
      },
    });

    uploaderInstance.init();

    uploaderInstance.bind("FilesAdded", function (up, files) {
      files.forEach(function (f) {
        var ext = (f.name || "").split(".").pop().toLowerCase();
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
            ')</span> <span class="mediupma-file-progress">0%</span></li>'
        );
      });
      up.refresh();
    });

    uploaderInstance.bind("BeforeUpload", function (up, file) {
      var target = ($("#mediupma-target-path").val() || MEDIUPMA.defaultTarget || "").trim();
      up.setOption("multipart_params", {
        action: "mediupma_upload_chunk",
        nonce: MEDIUPMA.nonce,
        targetSubdir: target,
        name: file.name,
        uploadId: file.id,
      });
      if (!isPaused) setStatus(MEDIUPMA.i18n.uploading);
    });

    uploaderInstance.bind("UploadProgress", function (up, file) {
      $bar.css("width", file.percent + "%");
      $("#" + file.id + " .mediupma-file-progress").text(file.percent + "%");
    });

    uploaderInstance.bind("Error", function (up, err) {
      var msg = (err && err.message) || MEDIUPMA.i18n.uploadError;
      try {
        var raw = err && (err.response || err.responseText);
        if (raw) {
          var resp = JSON.parse(raw);
          if (resp.data && resp.data.message) msg = resp.data.message;
        }
      } catch (e) {}
      setStatus(msg);
    });

    uploaderInstance.bind("FileUploaded", function (up, file, info) {
      try {
        var resp = JSON.parse(info.response || "{}");
        if (!resp.success) {
          var msg = (resp.data && resp.data.message) || MEDIUPMA.i18n.uploadError;
          $("#" + file.id).append(' <span class="mediupma-error">' + escHtml(msg) + "</span>");
          return;
        }
        $("#" + file.id).append(' <span class="mediupma-success">' + escHtml(MEDIUPMA.i18n.uploadCompleteOk) + "</span>");
      } catch (e) {
        $("#" + file.id).append(' <span class="mediupma-error">' + escHtml(MEDIUPMA.i18n.uploadError) + "</span>");
      }
    });

    uploaderInstance.bind("UploadComplete", function () {
      $bar.css("width", "0%");
      setStatus("");
      isPaused = false;
      refreshTree();
    });

    $("#mediupma-start").on("click", function (e) {
      e.preventDefault();
      if (!uploaderInstance.files || !uploaderInstance.files.length) {
        setStatus(MEDIUPMA.i18n.noFilesSelected);
        return;
      }
      isPaused = false;
      uploaderInstance.start();
    });

    $("#mediupma-pause").on("click", function (e) {
      e.preventDefault();
      if (!uploaderInstance) return;
      if (isPaused) {
        isPaused = false;
        uploaderInstance.start();
        $(this).text(MEDIUPMA.i18n.pause);
      } else {
        isPaused = true;
        uploaderInstance.stop();
        $(this).text(MEDIUPMA.i18n.resume);
      }
    });

    $("#mediupma-cancel-upload").on("click", function (e) {
      e.preventDefault();
      if (!uploaderInstance) return;
      uploaderInstance.stop();
      uploaderInstance.splice(0, uploaderInstance.files.length);
      $filelist.empty();
      $bar.css("width", "0%");
      setStatus("");
    });

    $("#mediupma-folder-input").on("change", function () {
      var input = this;
      if (!input.files || !input.files.length) return;
      var target = ($("#mediupma-target-path").val() || MEDIUPMA.defaultTarget || "").trim();

      Array.prototype.forEach.call(input.files, function (file) {
        var relPath = file.webkitRelativePath || file.name;
        var parts = relPath.split("/");
        parts.pop();
        var subdir = parts.join("/");
        var fullSubdir = target ? (subdir ? target + "/" + subdir : target) : subdir;

        var formData = new FormData();
        formData.append("action", "mediupma_admin_upload");
        formData.append("nonce", MEDIUPMA.nonce);
        formData.append("targetSubdir", fullSubdir);
        formData.append("file", file);

        $filelist.append(
          '<li class="mediupma-folder-upload">' +
            escHtml(relPath) +
            ' <span class="mediupma-file-progress">' +
            escHtml(MEDIUPMA.i18n.uploading) +
            "</span></li>"
        );

        $.ajax({
          url: MEDIUPMA.ajaxUrl,
          type: "POST",
          data: formData,
          processData: false,
          contentType: false,
          dataType: "json",
        })
          .done(function (resp) {
            var $item = $filelist.find(".mediupma-folder-upload").first();
            if (!resp || !resp.success) {
              $item.find(".mediupma-file-progress").text(MEDIUPMA.i18n.uploadError);
              return;
            }
            $item.find(".mediupma-file-progress").text(MEDIUPMA.i18n.uploadCompleteOk);
          })
          .fail(function () {
            $filelist.find(".mediupma-folder-upload .mediupma-file-progress").last().text(MEDIUPMA.i18n.uploadError);
          });
      });

      input.value = "";
      setTimeout(refreshTree, 1500);
    });

    $("#mediupma-browse-folder").on("click", function (e) {
      e.preventDefault();
      $("#mediupma-folder-input").trigger("click");
    });
  }

  function bindTreeEvents() {
    $(document).on("click", "#mediupma-refresh", function (e) {
      e.preventDefault();
      refreshTree();
    });

    $(document).on("input", "#mediupma-search, #mediupma-filter", function () {
      renderTree(treeData);
    });

    $(document).on("change", "#mediupma-select-all", function () {
      var checked = $(this).prop("checked");
      $(".mediupma-file-check:not(:disabled)").prop("checked", checked);
    });

    $(document).on("click", "#mediupma-import-selected", function (e) {
      e.preventDefault();
      var relatives = getSelectedRelatives();
      if (!relatives.length) {
        setStatus(MEDIUPMA.i18n.noFilesSelected);
        return;
      }
      setStatus(MEDIUPMA.i18n.importing);
      ajaxPost("mediupma_import_bulk", { relatives: JSON.stringify(relatives) })
        .done(function (resp) {
          if (!resp || !resp.success) throw new Error(MEDIUPMA.i18n.importError);
          setStatus(MEDIUPMA.i18n.bulkImportDone);
          refreshTree();
        })
        .fail(function (xhr) {
          setStatus((xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || MEDIUPMA.i18n.importError);
        });
    });

    $(document).on("click", ".mediupma-import", function (e) {
      e.preventDefault();
      var $btn = $(this);
      if ($btn.prop("disabled")) return;
      var rel = $btn.data("relative");
      if (!rel) return;
      $btn.prop("disabled", true).text(MEDIUPMA.i18n.importing);
      ajaxPost("mediupma_import_file", { relative: rel, destination: MEDIUPMA.importDestination })
        .done(function (resp) {
          if (!resp || !resp.success) throw new Error(MEDIUPMA.i18n.importError);
          $btn.text(MEDIUPMA.i18n.imported);
          if (resp.data && resp.data.editLink) {
            $btn.after(" ").after($("<a></a>", { href: resp.data.editLink, target: "_blank" }).text(MEDIUPMA.i18n.edit));
          }
          refreshTree();
        })
        .fail(function (xhr) {
          $btn.prop("disabled", false).text(MEDIUPMA.i18n.import);
          setStatus((xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || MEDIUPMA.i18n.importError);
        });
    });

    $(document).on("click", ".mediupma-import-folder", function (e) {
      e.preventDefault();
      var rel = $(this).data("relative");
      if (!rel) return;
      setStatus(MEDIUPMA.i18n.importing);
      ajaxPost("mediupma_import_folder", { relative: rel })
        .done(function () {
          setStatus(MEDIUPMA.i18n.bulkImportDone);
          refreshTree();
        })
        .fail(function (xhr) {
          setStatus((xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || MEDIUPMA.i18n.importError);
        });
    });

    $(document).on("click", ".mediupma-delete", function (e) {
      e.preventDefault();
      if (!window.confirm(MEDIUPMA.i18n.confirmDelete)) return;
      var $btn = $(this);
      var rel = $btn.data("relative");
      ajaxPost("mediupma_delete_item", { relative: rel })
        .done(function () {
          refreshTree();
        })
        .fail(function (xhr) {
          setStatus((xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || MEDIUPMA.i18n.requestFailed);
        });
    });

    $(document).on("click", ".mediupma-rename", function (e) {
      e.preventDefault();
      var rel = $(this).data("relative");
      var current = $(this).data("name") || "";
      var newName = window.prompt(MEDIUPMA.i18n.newNamePrompt, current);
      if (!newName || newName === current) return;
      ajaxPost("mediupma_rename_item", { relative: rel, newName: newName })
        .done(function () {
          refreshTree();
        })
        .fail(function (xhr) {
          setStatus((xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || MEDIUPMA.i18n.requestFailed);
        });
    });

    $(document).on("click", ".mediupma-move", function (e) {
      e.preventDefault();
      var rel = $(this).data("relative");
      var targetDir = window.prompt(MEDIUPMA.i18n.moveToPrompt, "");
      if (null === targetDir) return;
      ajaxPost("mediupma_move_item", { relative: rel, targetDir: targetDir })
        .done(function () {
          refreshTree();
        })
        .fail(function (xhr) {
          setStatus((xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || MEDIUPMA.i18n.requestFailed);
        });
    });

    $(document).on("click", ".mediupma-preview", function (e) {
      e.preventDefault();
      showPreview($(this).attr("data-url"), $(this).attr("data-mime"), $(this).attr("data-name"));
    });

    $(document).on("click", ".mediupma-copy-url", function (e) {
      e.preventDefault();
      var $btn = $(this);
      var url = $btn.attr("data-url") || "";

      copyToClipboard(url)
        .then(function () {
          flashCopyButton($btn);
        })
        .catch(function () {
          window.prompt(MEDIUPMA.i18n.copyUrl, url);
          setStatus(MEDIUPMA.i18n.copyFailed || MEDIUPMA.i18n.requestFailed);
        });
    });

    $(document).on("click", ".mediupma-modal-close, .mediupma-modal-backdrop", function () {
      hidePreview();
    });

    $(document).on("click", "#mediupma-load-activity", function (e) {
      e.preventDefault();
      ajaxPost("mediupma_get_activity", {})
        .done(function (resp) {
          var $list = $("#mediupma-activity").empty();
          var entries = (resp.data && resp.data.entries) || [];
          if (!entries.length) {
            $list.append("<li>" + escHtml(MEDIUPMA.i18n.noActivity) + "</li>");
            return;
          }
          entries.forEach(function (entry) {
            var date = entry.time ? new Date(entry.time * 1000).toLocaleString() : "";
            $list.append(
              "<li><strong>" +
                escHtml(entry.action || "") +
                "</strong> " +
                escHtml(entry.relative || "") +
                " <span class='mediupma-meta'>by " +
                escHtml(entry.user || "") +
                " @ " +
                escHtml(date) +
                "</span></li>"
            );
          });
        });
    });
  }

  $(function () {
    initUploader();
    bindTreeEvents();
    refreshTree();
  });
})(jQuery);
