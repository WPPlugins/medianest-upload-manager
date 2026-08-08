(function ($) {
  "use strict";

  $(function () {
    var $input = $(".mediupma-frontend-input");
    var $btn = $(".mediupma-frontend-btn");
    var $status = $(".mediupma-frontend-status");
    var $list = $(".mediupma-frontend-list");

    $btn.on("click", function () {
      $input.trigger("click");
    });

    $input.on("change", function () {
      var files = this.files;
      if (!files || !files.length) return;

      Array.prototype.forEach.call(files, function (file) {
        var formData = new FormData();
        formData.append("action", "mediupma_frontend_upload");
        formData.append("nonce", MEDIUPMA_FRONT.nonce);
        formData.append("targetSubdir", MEDIUPMA_FRONT.targetFolder || "");
        formData.append("file", file);

        $status.text(MEDIUPMA_FRONT.i18n.uploading);

        $.ajax({
          url: MEDIUPMA_FRONT.ajaxUrl,
          type: "POST",
          data: formData,
          processData: false,
          contentType: false,
          dataType: "json",
        })
          .done(function (resp) {
            if (!resp || !resp.success) {
              throw new Error((resp && resp.data && resp.data.message) || MEDIUPMA_FRONT.i18n.error);
            }
            $list.append("<li>" + file.name + " — " + MEDIUPMA_FRONT.i18n.success + "</li>");
            $status.text(MEDIUPMA_FRONT.i18n.success);
          })
          .fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || MEDIUPMA_FRONT.i18n.error;
            $status.text(msg);
          });
      });

      $input.val("");
    });
  });
})(jQuery);
