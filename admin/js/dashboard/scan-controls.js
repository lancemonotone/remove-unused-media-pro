/**
 * Handles Scan Controls on the RUMP Dashboard.
 *
 * Manages starting, stopping, and monitoring the media scan process via AJAX.
 */
(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", () => {
    const scanContainer = document.querySelector(".rump-scan-card");

    // --- !!! EXIT EARLY if this element is not found (we are not on the dashboard page) !!! ---
    if (!scanContainer) {
      // console.log('Scan controls container (.rump-scan-card) not found. Assuming not on Dashboard page.');
      return;
    }
    // --- END EARLY EXIT CHECK ---

    console.log("Initializing RUMP Scan Controls...");

    // --- Utility Functions (Copied from original admin.js) ---

    /**
     * Wrapper for the Fetch API to handle common WordPress AJAX tasks.
     * Assumes rumpLocalizedData.ajax_url and rumpLocalizedData.nonce are globally available.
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
      // Use the specific nonce for scan control actions
      const nonce = rumpLocalizedData.nonces?.scanControl;
      if (!nonce) {
        console.error(
          `Nonce 'scanControl' missing in rumpLocalizedData.nonces. Cannot proceed with action: ${action}`
        );
        throw new Error("Security nonce missing.");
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

    /**
     * Formats bytes into a human-readable string (KB, MB, GB, etc.).
     *
     * @param {number} bytes - The number of bytes.
     * @param {number} [decimals=2] - Number of decimal places.
     * @returns {string} Formatted file size string or '0 Bytes'/'?' if input is invalid.
     */
    function formatFileSize(bytes, decimals = 2) {
      if (bytes === null || bytes === undefined || isNaN(bytes)) return "?";
      if (bytes === 0) return "0 Bytes";

      const k = 1024;
      const dm = decimals < 0 ? 0 : decimals;
      const sizes = ["Bytes", "KB", "MB", "GB", "TB", "PB", "EB", "ZB", "YB"];

      const i = Math.floor(Math.log(bytes) / Math.log(k));
      const numberPart = parseFloat((bytes / Math.pow(k, i)).toFixed(dm));
      return `${numberPart.toLocaleString()} ${sizes[i]}`;
    }

    /**
     * Utility to safely update element's textContent.
     * @param {string|HTMLElement} selectorOrElement - CSS selector or direct element reference.
     * @param {string} content - Text content to set.
     */
    function safelyUpdateElementText(selectorOrElement, content) {
      try {
        const element =
          typeof selectorOrElement === "string"
            ? document.querySelector(selectorOrElement)
            : selectorOrElement;
        if (element) {
          element.textContent = content;
        }
      } catch (e) {
        /* ignore */
      }
    }

    // --- Scan Control Logic (Adapted from original admin.js) ---

    const RumpScanState = {
      isScanRunning: false,
      scanHasCompleted: false,
      pollingTimerId: null,
      elements: {},
    };

    function cacheScanElements() {
      const scanContainer = document.querySelector(".rump-scan-card");
      if (!scanContainer) return false;

      RumpScanState.elements = {
        scanContainer: scanContainer,
        startButton: scanContainer.querySelector("#rump-start-scan"),
        stopButton: scanContainer.querySelector("#rump-stop-scan-button"),
        progressContainer: scanContainer.querySelector(
          "#rump-scan-progress-container"
        ),
        progressBar: scanContainer.querySelector(".rump-progress-bar"),
        progressText: scanContainer.querySelector(".rump-progress-text"),
        scanDetails: scanContainer.querySelector(".rump-scan-details"), // Optional details area
        resultsLinkContainer: scanContainer.querySelector(
          "#rump-view-results-button-container"
        ),
        // Stats elements (for updating after completion)
        totalImagesStat: document.getElementById("rump-stats-total-images"),
        unusedCountStat: document.getElementById("rump-stats-unused-count"),
        savingsStat: document.getElementById("rump-stats-potential-savings"),
        statsGrid: document.querySelector(".rump-stats-card .rump-stats-grid"),
      };
      return true;
    }

    /**
     * Updates the scan progress UI elements.
     * @param {object} data - The progress data object.
     */
    function updateScanProgress(data) {
      const { progressContainer, progressBar, progressText, scanDetails } =
        RumpScanState.elements;
      if (!progressContainer) return;

      let percentage = 0;
      let statusMsg =
        rumpLocalizedData.strings?.status_unknown || "Status unknown";
      const errors =
        data.error_count > 0
          ? ` (${data.error_count} ${
              rumpLocalizedData.strings?.errorsSuffix || "errors"
            })`
          : "";

      if (data.status === "indexing_verifiers") {
        const indexedCount = data.indexed_verifiers_count ?? 0;
        const totalVerifiers = data.total_verifiers_count ?? 0;
        percentage =
          totalVerifiers > 0
            ? Math.round((indexedCount / totalVerifiers) * 100)
            : 0;

        statusMsg = data.message
          ? data.message + errors // Prefer backend message
          : `${
              rumpLocalizedData.strings?.phase1_indexing ||
              "Phase 1: Indexing data sources..."
            } ${indexedCount}/${totalVerifiers}${errors}`;

        if (
          scanDetails &&
          data.pending_verifiers &&
          data.pending_verifiers.length > 0 &&
          indexedCount < totalVerifiers
        ) {
          const pendingList = data.pending_verifiers.filter(
            (slug) => slug !== data.currently_processing_verifier
          );
          if (pendingList.length > 0) {
            safelyUpdateElementText(
              scanDetails,
              `${
                rumpLocalizedData.strings?.waitingFor || "Still pending"
              }: ${pendingList.join(", ")}`
            );
          } else {
            safelyUpdateElementText(
              scanDetails,
              data.currently_processing_verifier &&
                indexedCount < totalVerifiers
                ? rumpLocalizedData.strings?.finishingUp ||
                    "Finishing current step..."
                : ""
            );
          }
        } else if (scanDetails) {
          safelyUpdateElementText(scanDetails, "");
        }
      } else if (data.status === "in_progress") {
        const processed = data.processed ?? 0;
        const total = data.total ?? 0;
        percentage =
          data.percentage !== undefined
            ? data.percentage
            : total > 0
            ? Math.round((processed / total) * 100)
            : 0;
        statusMsg = data.message
          ? data.message + errors // Prefer backend message
          : `${
              rumpLocalizedData.strings?.phase2_scanning ||
              "Phase 2: Scanning attachments..."
            } ${percentage}% (${processed.toLocaleString()}/${total.toLocaleString()})${errors}`;
        if (scanDetails) {
          safelyUpdateElementText(scanDetails, ""); // Clear details from indexing phase
        }
      } else if (data.status === "complete") {
        percentage = 100;
        statusMsg =
          data.message ||
          rumpLocalizedData.strings?.scan_complete ||
          "Scan complete.";
        statusMsg += errors;
        if (scanDetails) {
          /*safelyUpdateElementText(scanDetails, '');*/
        }
      } else if (data.status === "stopped") {
        percentage = data.percentage !== undefined ? data.percentage : 0; // Use last known percentage
        statusMsg =
          data.message ||
          rumpLocalizedData.strings?.scan_stopped ||
          "Scan stopped.";
        statusMsg += errors;
        if (scanDetails) {
          /*safelyUpdateElementText(scanDetails, '');*/
        }
      } else if (data.status === "error") {
        percentage = data.percentage !== undefined ? data.percentage : 0;
        statusMsg =
          data.message ||
          rumpLocalizedData.strings?.scan_error ||
          "Scan error occurred.";
        // Errors count is already part of 'errors' variable, but data.message might be more specific.
        if (scanDetails) {
          /*safelyUpdateElementText(scanDetails, '');*/
        }
      } else if (data.status === "idle") {
        percentage = 0;
        statusMsg =
          data.message ||
          rumpLocalizedData.strings?.status_idle ||
          "Scan is idle.";
        if (scanDetails && data.total_verifiers_count > 0) {
          // safelyUpdateElementText(scanDetails, `Ready to index ${data.total_verifiers_count} data sources.`);
        } else if (scanDetails) {
          // safelyUpdateElementText(scanDetails, '');
        }
      } else {
        // Fallback for unknown status or if data.message is not present
        const processed = data.processed ?? 0;
        const total = data.total ?? 0;
        percentage =
          data.percentage !== undefined
            ? data.percentage
            : total > 0
            ? Math.round((processed / total) * 100)
            : 0;
        statusMsg =
          data.message ||
          `${
            rumpLocalizedData.strings?.scanProgressPrefix || "Progress"
          }: ${percentage}% (${processed.toLocaleString()}/${total.toLocaleString()})${errors}`;
      }

      // Append duration if available (excluding idle)
      if (data.human_duration && data.status !== "idle") {
        statusMsg += ` - ${
          rumpLocalizedData.strings?.elapsedPrefix || "Elapsed"
        }: ${data.human_duration}`;
      }

      if (progressBar) {
        progressBar.style.width = `${percentage}%`;
        progressBar.setAttribute("aria-valuenow", percentage);
      }

      if (progressText) {
        safelyUpdateElementText(progressText, statusMsg);
      }
      // Add last updated time? scanDetails...
    }

    /**
     * Handles UI updates when scan completes successfully.
     * @param {object} data - Final results summary data.
     */
    function onScanComplete(data) {
      if (RumpScanState.scanHasCompleted) return;
      RumpScanState.scanHasCompleted = true;
      RumpScanState.isScanRunning = false;
      stopPolling();

      const {
        progressContainer,
        progressBar,
        progressText,
        resultsLinkContainer,
        startButton,
        stopButton,
        totalImagesStat,
        unusedCountStat,
        savingsStat,
        statsGrid,
      } = RumpScanState.elements;

      if (progressContainer) {
        progressContainer.classList.remove("rump-scan-in-progress");
        progressContainer.classList.add("rump-scan-complete");
      }
      if (progressBar) {
        progressBar.style.width = "100%";
        progressBar.setAttribute("aria-valuenow", 100);
      }

      let completionMessage = `${
        rumpLocalizedData.strings?.scanCompletePrefix || "Scan complete!"
      } ${rumpLocalizedData.strings?.foundPrefix || "Found"} ${
        data.unused_count?.toLocaleString() || "0"
      } ${rumpLocalizedData.strings?.unusedSuffix || "unused attachments"}`;
      if (data.human_size) {
        completionMessage += ` (${data.human_size})`;
      }
      if (data.human_duration) {
        completionMessage += `. ${
          rumpLocalizedData.strings?.durationPrefix || "Duration:"
        } ${data.human_duration}`;
      }
      completionMessage += ".";
      safelyUpdateElementText(progressText, completionMessage);

      // Fetch fresh stats and update the dashboard widget
      rumpFetch("rump_get_fresh_stats")
        .then((statsResponse) => {
          const getFormattedNumber = (value) =>
            value === null || value === undefined || isNaN(value)
              ? "0" // Default to "0" instead of "?" if value is problematic
              : Number(value).toLocaleString();

          // Check if stats are genuinely available
          if (statsResponse && statsResponse.stats_available === true) {
            safelyUpdateElementText(
              totalImagesStat,
              getFormattedNumber(statsResponse.total)
            );
            safelyUpdateElementText(
              unusedCountStat,
              getFormattedNumber(statsResponse.unused)
            );
            safelyUpdateElementText(
              savingsStat,
              formatFileSize(statsResponse.unused_size) // formatFileSize already handles 0
            );

            if (statsGrid) {
              statsGrid.classList.add("rump-stat-highlight");
              setTimeout(
                () => statsGrid.classList.remove("rump-stat-highlight"),
                1500
              );
            }
          } else {
            // Stats are not available (e.g., fresh install, transient expired)
            // This is now a normal, non-error path.
            // statsResponse might contain default values (total:0, etc.) from PHP.
            safelyUpdateElementText(unusedCountStat, "0");
            safelyUpdateElementText(savingsStat, "0 Bytes");
          }
        })
        .catch((error) => {
          // This catch is now for actual network errors or unexpected server errors
          // from rump_get_fresh_stats, not for the "no stats available" case.
          console.error(
            "Error truly fetching fresh stats (network/unexpected):",
            error
          );
          safelyUpdateElementText(totalImagesStat, "?"); // Keep '?' for true errors
          safelyUpdateElementText(unusedCountStat, "?");
          safelyUpdateElementText(savingsStat, "?");
        });

      // Update and show the results link container
      if (resultsLinkContainer) {
        resultsLinkContainer.style.display = "block";
        const summaryText =
          resultsLinkContainer.querySelector("p:first-of-type"); // Adjust selector if needed
        if (summaryText) {
          let resultSummary = `${
            rumpLocalizedData.strings?.lastScanPrefix || "Last scan found"
          } <strong>${data.unused_count?.toLocaleString() || "0"}</strong> ${
            rumpLocalizedData.strings?.unusedSuffix || "unused images"
          }`;
          if (data.human_size) {
            resultSummary += ` (<strong>${data.human_size}</strong>)`;
          }
          resultSummary += ".";
          summaryText.innerHTML = resultSummary; // Use innerHTML because of <strong>
        }
      }

      // Toggle buttons
      if (startButton) startButton.style.display = "inline-block";
      if (stopButton) stopButton.style.display = "none";
    }

    /**
     * Displays an error message in the scan status area.
     * @param {string|Error} errorOrMessage - Error message or Error object.
     */
    function handleScanError(errorOrMessage) {
      RumpScanState.isScanRunning = false;
      stopPolling();

      const message =
        errorOrMessage instanceof Error
          ? errorOrMessage.message
          : errorOrMessage;
      const code =
        errorOrMessage instanceof Error ? errorOrMessage.code : "unknown";
      const { progressContainer, progressText, startButton, stopButton } =
        RumpScanState.elements;

      if (progressContainer) {
        progressContainer.style.display = "block"; // Ensure it's visible to show the error
        progressContainer.classList.add("rump-scan-error");
        progressContainer.classList.remove("rump-scan-in-progress");
      }
      safelyUpdateElementText(
        progressText,
        `${
          rumpLocalizedData.strings?.scanErrorPrefix || "Error:"
        } ${message} (Code: ${code})`
      );

      // Toggle buttons
      if (startButton) startButton.style.display = "inline-block";
      if (stopButton) stopButton.style.display = "none";
    }

    /**
     * Shows the scan progress UI elements and hides the start button.
     */
    function showScanProgressUI() {
      const {
        progressContainer,
        progressBar,
        progressText,
        startButton,
        stopButton,
        resultsLinkContainer,
      } = RumpScanState.elements;
      if (progressContainer) {
        progressContainer.style.display = "block";
        progressContainer.classList.add("rump-scan-in-progress");
        progressContainer.classList.remove(
          "rump-scan-complete",
          "rump-scan-error"
        );
      }
      if (progressBar) {
        progressBar.style.width = "0%";
        progressBar.setAttribute("aria-valuenow", 0);
      }
      safelyUpdateElementText(
        progressText,
        rumpLocalizedData.strings?.scanInitializing || "Initializing scan..."
      );
      if (startButton) startButton.style.display = "none";
      if (stopButton) stopButton.style.display = "inline-block";
      if (resultsLinkContainer) resultsLinkContainer.style.display = "none"; // Hide results link
    }

    /**
     * Hides the scan progress UI and shows the start button.
     */
    function hideScanProgressUI() {
      const { progressContainer, startButton, stopButton } =
        RumpScanState.elements;
      if (progressContainer) {
        progressContainer.style.display = "none";
        progressContainer.classList.remove(
          "rump-scan-in-progress",
          "rump-scan-complete",
          "rump-scan-error"
        );
      }
      if (startButton) startButton.style.display = "inline-block";
      if (stopButton) stopButton.style.display = "none";
      // Logic to show/hide results button handled by completion/error states
    }

    // New helper function to fetch and display stats, typically on error or as a fallback
    async function fetchAndDisplayFreshStatsFallbackOnError() {
      const { unusedCountStat, savingsStat, totalImagesStat } =
        RumpScanState.elements;
      // console.log("Attempting to fetch fresh stats as a fallback..."); // Optional debug
      try {
        const statsResponse = await rumpFetch("rump_get_fresh_stats");
        const getFormattedNumber = (value) =>
          value === null || value === undefined || isNaN(value)
            ? "0"
            : Number(value).toLocaleString();

        // Update total images from fresh stats if available
        if (
          totalImagesStat &&
          statsResponse &&
          statsResponse.hasOwnProperty("total")
        ) {
          safelyUpdateElementText(
            totalImagesStat,
            getFormattedNumber(statsResponse.total)
          );
        } else if (totalImagesStat) {
          // If not in statsResponse and it's a fallback from an error, show '?'
          safelyUpdateElementText(totalImagesStat, "?");
        }

        if (statsResponse && statsResponse.stats_available === true) {
          safelyUpdateElementText(
            unusedCountStat,
            getFormattedNumber(statsResponse.unused)
          );
          safelyUpdateElementText(
            savingsStat,
            formatFileSize(statsResponse.unused_size)
          );
        } else {
          // Default to "0" if stats are not available from rump_get_fresh_stats
          safelyUpdateElementText(unusedCountStat, "0");
          safelyUpdateElementText(savingsStat, "0 Bytes");
        }
      } catch (fetchError) {
        console.error(
          "Error fetching fresh stats during fallback:",
          fetchError
        );
        if (totalImagesStat) safelyUpdateElementText(totalImagesStat, "?");
        safelyUpdateElementText(unusedCountStat, "?");
        safelyUpdateElementText(savingsStat, "?");
      }
    }

    /**
     * Checks scan status on page load and resumes polling if necessary.
     */
    async function checkInitialScanStatus() {
      try {
        const data = await rumpFetch("rump_get_current_progress"); // data from rump_scan_state
        if (data.status === "in_progress") {
          RumpScanState.isScanRunning = true;
          RumpScanState.scanHasCompleted = false; // Reset if a scan is found to be running
          showScanProgressUI();
          updateScanProgress(data);
          startPolling();
        } else {
          // For "complete", "stopped", "error", or any other non-in-progress state
          RumpScanState.isScanRunning = false;
          // onScanComplete will set scanHasCompleted = true if not already.
          // It also calls rump_get_fresh_stats to update dashboard widgets
          // with data from the rump_media_usage_stats transient (last completed scan).
          // The 'data' object passed here (from current progress/scan_state) is used by onScanComplete
          // for its primary completion message in the progress bar area.
          onScanComplete(data);

          // If the status was specifically an error, ensure error styling and message
          // are applied to the progress area *after* onScanComplete has run.
          if (data.status === "error") {
            handleScanError(
              data.error_message ||
                rumpLocalizedData.strings?.scanTerminatedError ||
                "Scan previously ended with an error."
            );
          }
          // No special handling for "stopped" here, as onScanComplete effectively treats it
          // like a form of completion for UI finalization and dashboard stats refresh.
        }
      } catch (error) {
        console.error("Failed to check initial scan status:", error);
        RumpScanState.isScanRunning = false;
        hideScanProgressUI(); // Show basic "Start Scan" UI

        // Attempt to load fresh stats for dashboard widgets even if checking current status failed.
        await fetchAndDisplayFreshStatsFallbackOnError();
      }
    }

    /**
     * Checks progress via polling and triggers next batch if needed.
     */
    async function checkScanProgress() {
      if (!RumpScanState.pollingTimerId || !RumpScanState.isScanRunning) {
        stopPolling();
        return;
      }

      try {
        const data = await rumpFetch("rump_get_current_progress");
        RumpScanState.isScanRunning = data.status === "in_progress";

        if (data.status === "in_progress") {
          updateScanProgress(data);
          // Trigger next actual processing batch - polling drives the scan
          processNextScanBatch();
          // Polling will be restarted by processNextScanBatch
        } else if (data.status === "complete") {
          onScanComplete(data);
        } else if (data.status === "stopped" || data.status === "error") {
          const err = new Error(
            data.error_message || `Scan found in '${data.status}' state.`
          );
          err.code = `scan_${data.status}`;
          handleScanError(err);
        } else {
          // Idle or unknown state, stop scan UI
          RumpScanState.isScanRunning = false;
          stopPolling();
          hideScanProgressUI();
        }
      } catch (error) {
        handleScanError(error); // Stop polling on error
      }
    }

    /**
     * Processes the next scan batch.
     */
    async function processNextScanBatch() {
      if (!RumpScanState.isScanRunning) {
        console.log("processNextScanBatch called but scan is not running.");
        stopPolling(); // Ensure polling stops if called erroneously
        return;
      }

      try {
        const response = await rumpFetch("rump_process_next_batch");

        // Update UI based on the current phase (indexing or scanning) or completion
        if (
          response.status === "in_progress" ||
          response.status === "indexing_verifiers"
        ) {
          updateScanProgress(response);
          // Continue polling as scan is still active in one of its phases
          // The polling interval might be adjusted based on phase if needed, but default is fine
          startPolling(); // Ensure polling continues for active scan phases
        } else if (response.status === "complete") {
          onScanComplete(response); // This also stops polling
          // No need to call updateScanProgress here as onScanComplete handles final UI state
        } else {
          // This case handles 'scan_stopped', 'scan_error', 'no_scan_state', etc.
          // which are sent as success:true by the handler but indicate non-processing states.
          console.warn(
            `Scan polling received non-processing status: ${response.status}, message: ${response.message}`
          );
          RumpScanState.isScanRunning = false; // Stop logical run state
          stopPolling();
          // Update UI to reflect the terminal state (e.g., stopped, error)
          updateScanProgress(response); // Use updateScanProgress to show the message and final state
          // Potentially call a specific error/stopped handler if more complex UI changes are needed
          // For now, updateScanProgress should cover showing the message.
          if (response.status === "error" || response.code?.includes("error")) {
            // Could call handleScanError if more specific error handling is desired.
            // For now, updateScanProgress with the error message suffices.
          }
        }
      } catch (error) {
        console.error("Error during scan batch processing:", error);
        handleScanError(error); // This will stop polling and update UI
      }
    }

    /**
     * Initializes and starts a new media scan.
     */
    async function startScan() {
      if (RumpScanState.isScanRunning) return;
      if (
        !confirm(
          rumpLocalizedData.confirm_start_scan || "Start a new media scan?"
        )
      )
        return;

      RumpScanState.isScanRunning = true;
      RumpScanState.scanHasCompleted = false;
      showScanProgressUI();
      safelyUpdateElementText(
        RumpScanState.elements.progressText,
        rumpLocalizedData.strings?.scanInitializing || "Initializing scan..."
      );

      try {
        const initialScanData = await rumpFetch("rump_initiate_scan");
        // Use the actual status and total from the initiate_scan response
        updateScanProgress({
          processed: 0, // Initial processing is 0
          total: initialScanData.total || 0,
          status: initialScanData.status || "indexing_verifiers", // Default to indexing_verifiers if status is missing
          message: initialScanData.message, // Use message from backend if available
          // Pass along other relevant fields from initialScanData if needed by updateScanProgress
          indexed_verifiers_count: initialScanData.indexed_verifiers_count,
          total_verifiers_count: initialScanData.total_verifiers_count,
          pending_verifiers: initialScanData.pending_verifiers,
          currently_processing_verifier:
            initialScanData.currently_processing_verifier,
        });
        // Make sure RumpScanState.isScanRunning is true so polling starts/continues
        RumpScanState.isScanRunning = true;
        processNextScanBatch(); // Start the first batch processing or get first indexing status
      } catch (error) {
        handleScanError(error);
      }
    }

    /**
     * Requests the server to stop the current scan.
     */
    async function stopScan() {
      if (!RumpScanState.isScanRunning) return;
      if (
        !confirm(
          rumpLocalizedData.stop_scan_confirm || "Stop the current scan?"
        )
      )
        return;

      const { stopButton, progressText, startButton } = RumpScanState.elements;

      // Optimistically update UI
      RumpScanState.isScanRunning = false; // Stop local processing/polling first
      stopPolling();
      if (stopButton) {
        stopButton.disabled = true;
        safelyUpdateElementText(
          stopButton,
          rumpLocalizedData.strings?.stoppingScan || "Stopping..."
        );
      }
      safelyUpdateElementText(
        progressText,
        rumpLocalizedData.strings?.stoppingScan || "Stopping..."
      );

      try {
        const data = await rumpFetch("rump_stop_scan");
        safelyUpdateElementText(
          progressText,
          data.message ||
            rumpLocalizedData.strings?.scanStopped ||
            "Scan stopped."
        );
        // Final UI update based on server response
        hideScanProgressUI(); // Ensure scan UI is hidden
        if (data.final_state) {
          // Show final progress if available
          handleScanError(
            `Scan stopped. (Final progress: ${data.final_state.percentage}%)`
          );
        } else {
          handleScanError(
            data.message ||
              rumpLocalizedData.strings?.scanStopped ||
              "Scan stopped."
          );
        }
      } catch (error) {
        handleScanError(`Stop request failed: ${error.message}`);
      } finally {
        if (stopButton) {
          stopButton.disabled = false;
          safelyUpdateElementText(
            stopButton,
            rumpLocalizedData.strings?.stopScanButton || "Stop Scan"
          );
        }
        // Ensure correct buttons are visible after stop attempt
        if (startButton) startButton.style.display = "inline-block";
        if (stopButton) stopButton.style.display = "none";

        // Always attempt to refresh dashboard stats after a stop action
        await fetchAndDisplayFreshStatsFallbackOnError();
      }
    }

    /** Stops the progress polling timer. */
    function stopPolling() {
      if (RumpScanState.pollingTimerId) {
        clearTimeout(RumpScanState.pollingTimerId);
        RumpScanState.pollingTimerId = null;
      }
    }

    /** Starts the progress polling timer. */
    function startPolling() {
      stopPolling(); // Clear existing timer
      if (!RumpScanState.isScanRunning) return;

      RumpScanState.pollingTimerId = setTimeout(() => {
        // Instead of checkScanProgress, directly trigger next batch
        // This assumes processNextScanBatch handles progress updates and rescheduling
        processNextScanBatch();
      }, rumpLocalizedData.poll_interval || 5000);
    }

    // --- Main Initialization ---

    function initializeDashboardScanControls() {
      if (!cacheScanElements()) {
        console.warn(
          "Required dashboard scan elements not found. Scan controls disabled."
        );
        return;
      }

      const { startButton, stopButton } = RumpScanState.elements;

      if (startButton) {
        startButton.addEventListener("click", (e) => {
          e.preventDefault();
          startScan();
        });
      }
      if (stopButton) {
        stopButton.addEventListener("click", (e) => {
          e.preventDefault();
          stopScan();
        });
      }

      checkInitialScanStatus(); // Check status on page load
    }

    // Run initialization when the DOM is ready
    initializeDashboardScanControls();
  });
})(); // End IIFE
