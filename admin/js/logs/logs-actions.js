/**
 * Handles actions on the RUMP Logs page.
 */
(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", () => {
    // Check if we're on the logs page by looking for the actual elements
    const clearLogsBtn = document.getElementById("rump-clear-logs");
    const logsTable = document.querySelector(".rump-logs-table");

    // Exit early if we're not on the logs page
    if (!clearLogsBtn && !logsTable) {
      return;
    }

    console.log("Initializing RUMP Logs Actions...");

    // --- Utility Functions ---

    /**
     * Wrapper for the Fetch API to handle common WordPress AJAX tasks.
     * Assumes rumpLocalizedData.ajax_url and necessary nonces are globally available.
     *
     * @param {string} action - The wp_ajax_ action hook.
     * @param {object} [data={}] - Data payload for the request.
     * @param {string} [method='POST'] - HTTP method.
     * @returns {Promise<object>} Promise resolving with the parsed JSON response data (response.data part).
     * @throws {Error} Throws an error for network issues or non-successful AJAX responses.
     */
    async function rumpFetch(action, data = {}, method = "POST") {
      // Ensure rumpLocalizedData is available
      if (typeof rumpLocalizedData === "undefined") {
        console.error(
          "rumpLocalizedData is not defined. AJAX calls will fail."
        );
        throw new Error("Localization data (rumpLocalizedData) missing.");
      }

      const body = new URLSearchParams();
      body.append("action", action);

      // Use the specific nonce for log actions
      const nonce = rumpLocalizedData.nonces?.clearLogs;
      if (!nonce) {
        console.error(
          `Nonce 'clearLogs' missing in rumpLocalizedData.nonces. Cannot proceed with action: ${action}`
        );
        throw new Error("Security nonce missing for logs action.");
      }
      body.append("nonce", nonce);

      for (const key in data) {
        if (Object.hasOwnProperty.call(data, key)) {
          body.append(key, data[key]);
        }
      }

      const options = {
        method: method,
        headers: {
          "Content-Type": "application/x-www-form-urlencoded",
        },
        body: body,
        credentials: "same-origin",
      };

      try {
        const response = await fetch(rumpLocalizedData.ajax_url, options);

        if (!response.ok) {
          throw new Error(`HTTP error! Status: ${response.status}`);
        }

        const result = await response.json();

        if (result.success === false) {
          const errorMessage =
            result.data?.message ||
            (typeof result.data === "string"
              ? result.data
              : "Unknown server error");
          const errorCode = result.data?.code || "unknown_ajax_error";
          const error = new Error(errorMessage);
          error.code = errorCode;
          error.data = result.data || {};
          throw error;
        }
        return result.data || {}; // Return data part or empty object
      } catch (error) {
        if (!error.code) {
          error.message = `${
            rumpLocalizedData.strings?.network_error || "Network Error"
          } (Action: ${action}, Details: ${error.message})`;
          error.code = "network_error";
        }
        throw error;
      }
    }

    // --- Logs Page Logic ---

    /**
     * Initialize logs page functionality.
     */
    function initLogsPage() {
      const clearLogsBtn = document.getElementById("rump-clear-logs");
      const logsTableBody = document.querySelector(".rump-logs-table tbody"); // Target tbody for clearing

      if (clearLogsBtn && logsTableBody) {
        // Prevent default link behavior if it's an anchor
        if (clearLogsBtn.tagName === "A") {
          clearLogsBtn.addEventListener("click", (e) => e.preventDefault());
        }

        clearLogsBtn.addEventListener("click", async () => {
          if (
            !confirm(
              rumpLocalizedData.strings?.confirmClearLogs ||
                "Are you sure you want to clear all logs?"
            )
          ) {
            return;
          }

          clearLogsBtn.disabled = true;
          clearLogsBtn.textContent =
            rumpLocalizedData.strings?.clearingLogs || "Clearing...";

          try {
            await rumpFetch("rump_clear_logs");

            // Clear the table body and keep table structure
            logsTableBody.innerHTML = `<tr><td colspan="4">${
              rumpLocalizedData.strings?.noLogsFound || "No logs found."
            }</td></tr>`;

            // Reset pagination to show empty state (matches PHP behavior)
            const paginationContainer = document
              .querySelector(".rump-logs-table")
              .closest(".rump-card")
              .querySelector(".tablenav:not(.top)");
            if (paginationContainer) {
              const tablenav =
                paginationContainer.querySelector(".tablenav-pages");
              if (tablenav) {
                // Reset to show 0 items and no page links
                tablenav.innerHTML =
                  '<span class="displaying-num">0 items</span>';
              }
            }
          } catch (error) {
            alert(
              rumpLocalizedData.strings?.errorClearingLogs ||
                `Error clearing logs: ${error.message}`
            );
          } finally {
            clearLogsBtn.disabled = false;
            clearLogsBtn.textContent =
              rumpLocalizedData.strings?.clearLogsButton || "Clear Logs";
          }
        });
      } else {
        if (!clearLogsBtn)
          console.warn("Clear Logs button (#rump-clear-logs) not found.");
        if (!logsTableBody)
          console.warn("Logs table body (.rump-logs-table tbody) not found.");
      }
    }

    // Initialize logs page functionality
    initLogsPage();
  }); // End DOMContentLoaded
})(); // End IIFE
