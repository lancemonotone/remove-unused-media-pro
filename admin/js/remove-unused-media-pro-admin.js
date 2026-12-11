/**
 * Admin JavaScript for Remove Unused Media Pro.
 *
 * @package    RemoveUnusedMediaPro
 */

(function ($) {
  "use strict";

  /**
   * Initialize the admin functionality.
   */
  function init() {
    // Initialize tooltips
    $(".rump-tooltip").tooltip({
      content: function () {
        return $(this).attr("title");
      },
      position: {
        my: "center bottom-20",
        at: "center top",
        using: function (position, feedback) {
          $(this).css(position);
          $("<div>")
            .addClass("arrow")
            .addClass(feedback.vertical)
            .addClass(feedback.horizontal)
            .appendTo(this);
        },
      },
    });

    // Initialize tabs
    $("#rump-tabs").tabs();

    // Handle URL with tab hash
    var hash = window.location.hash;
    if (hash) {
      var tabIndex = $('#rump-tabs a[href="' + hash + '"]')
        .parent()
        .index();
      if (tabIndex >= 0) {
        $("#rump-tabs").tabs("option", "active", tabIndex);
      }
    }

    // Update URL when tab changes
    $("#rump-tabs").on("tabsactivate", function (event, ui) {
      var newUrl =
        window.location.href.split("#")[0] + ui.newTab.find("a").attr("href");
      history.replaceState(null, null, newUrl);
    });
  }

  // Initialize when document is ready
  $(document).ready(init);

  // Localization is handled by rumpLocalizedData provided via wp_localize_script.
})(jQuery);
