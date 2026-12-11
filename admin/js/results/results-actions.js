/**
 * Handles actions on the RUMP Results page.
 * Includes settings updates, bulk selections, and item deletion.
 */
(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", () => {
    const resultsTable = document.querySelector(".rump-results-table");
    const bulkActionsForm = document.getElementById("rump-bulk-actions-form");

    // --- !!! EXIT EARLY if essential elements are not found (we are not on the Results page) !!! ---
    if (!resultsTable && !bulkActionsForm) {
      // console.log('Results table (.rump-results-table) or bulk actions form not found. Assuming not on Results page.');
      return;
    }
    // --- END EARLY EXIT CHECK ---

    console.log("Initializing RUMP Results Actions...");

    // Polyfill for Element.remove() if needed
    // if (!('remove' in Element.prototype)) { ... }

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

      // Determine appropriate nonce based on action
      let nonceKey = "general"; // Default
      let nonceValue = null;

      if (action === "rump_delete_media") {
        nonceKey = "deleteMedia";
      } else if (action === "rump_trash_action") {
        nonceKey = "trashAction";
      } else if (action === "rump_update_setting") {
        nonceKey = "updateSetting"; // Match the nonce name used in PHP for this action
      }
      // Add other specific nonce handling here if needed for other actions

      nonceValue = rumpLocalizedData.nonces?.[nonceKey];

      if (!nonceValue) {
        console.error(
          `Nonce for key '${nonceKey}' missing in rumpLocalizedData.nonces. Cannot proceed with action: ${action}`
        );
        throw new Error(
          `Nonce for key '${nonceKey}' missing in rumpLocalizedData.nonces. Cannot proceed with action: ${action}`
        );
      }

      body.append("nonce", nonceValue); // Add the nonce to the request body

      for (const key in data) {
        if (Object.hasOwnProperty.call(data, key)) {
          // Handle array data correctly for URLSearchParams
          if (Array.isArray(data[key])) {
            data[key].forEach((item) => body.append(`${key}[]`, item));
          } else {
            body.append(key, data[key]);
          }
        }
      }

      const options = {
        method: method,
        headers: {
          "Content-Type": "application/x-www-form-urlencoded",
        },
        body: body,
        credentials: "same-origin", // Important for logged-in state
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

    // --- Initialization and Logic ---

    function initResultsPage() {
      // Check if we are actually on the results page
      const resultsTable = document.querySelector(".rump-results-table");
      if (!resultsTable) return;

      // Cache elements needed for this page
      const elements = {
        settingCheckboxes: document.querySelectorAll(
          '.rump-operation-settings input[type="checkbox"]'
        ),
        selectAllTop: document.getElementById("rump-bulk-select"),
        selectAllBottom: document.getElementById("rump-bulk-select-bottom"),
        selectAllBtnTop: document.getElementById("rump-select-all"),
        selectAllBtnBottom: document.getElementById("rump-select-all-bottom"),
        deselectAllBtnTop: document.getElementById("rump-deselect-all"),
        deselectAllBtnBottom: document.getElementById(
          "rump-deselect-all-bottom"
        ),
        itemCheckboxes: document.querySelectorAll(".rump-attachment-cb"),
        bulkDeleteBtnTop: document.getElementById("rump-delete-selected"),
        bulkDeleteBtnBottom: document.getElementById(
          "rump-delete-selected-bottom"
        ),
        resultsTableBody: resultsTable.querySelector("tbody"), // For event delegation on delete
        itemCountDisplays: document.querySelectorAll(".displaying-num"), // Get all count displays
        trashSettingCheckbox: document.getElementById("rump-move-to-trash"),
        deletionDescription: document.querySelector(
          ".rump-deletion-description"
        ),
        singleDeleteButtons: document.querySelectorAll(".rump-delete-single"), // Query all at once
        bulkActionButtons: document.querySelectorAll(
          "#rump-delete-selected, #rump-delete-selected-bottom, .rump-delete-single"
        ), // For UI update
        // New elements for bulk actions
        selectionBanner: document.getElementById("rump-selection-banner"),
        selectAllItemsBtn: document.getElementById("rump-select-all-items"),
        clearSelectionBtn: document.getElementById("rump-clear-selection"),
        deleteAllBtn: document.getElementById("rump-delete-all"),
        deleteAllBtnBottom: document.getElementById("rump-delete-all-bottom"),
        actionTextSelected: document.querySelectorAll(
          ".rump-action-text-selected"
        ),
        actionTextAll: document.querySelectorAll(".rump-action-text-all"),
        enhancedConfirmModal: document.getElementById(
          "rump-enhanced-confirm-modal"
        ),
        progressModal: document.getElementById("rump-progress-modal"),
      };

      // Add bulk action state management
      const bulkState = {
        selectedCount: 0,
        totalItems: 0,
        allSelected: false,

        init() {
          // Get total items from the page - try multiple sources
          const displayingNum = document.querySelector(".displaying-num");
          if (displayingNum) {
            const match = displayingNum.textContent.match(/(\d+)/);
            this.totalItems = match ? parseInt(match[1], 10) : 0;
          }

          // Fallback: try to get from total items span in banner
          if (this.totalItems === 0) {
            const totalItemsSpan = document.querySelector("#rump-total-items");
            if (totalItemsSpan) {
              this.totalItems = parseInt(totalItemsSpan.textContent) || 0;
            }
          }

          console.log(
            "[RUMP Bulk Actions] Initialized with total items:",
            this.totalItems
          );
          console.log("[RUMP Bulk Actions] Elements found:", {
            selectionBanner: !!elements.selectionBanner,
            deleteAllBtn: !!elements.deleteAllBtn,
            trashCheckbox: !!elements.trashSettingCheckbox,
          });

          this.bindEvents();
          this.updateTrashLabels(); // Initial update
        },

        updateSelectionBanner() {
          const banner = elements.selectionBanner;
          if (!banner) return;

          const selectedInfo = banner.querySelector(".rump-selection-info");
          const allSelectedInfo = banner.querySelector(
            ".rump-all-selected-info"
          );

          if (this.allSelected) {
            selectedInfo.style.display = "none";
            allSelectedInfo.style.display = "block";
            allSelectedInfo.querySelector(
              "#rump-all-selected-count"
            ).textContent = this.totalItems;
            if (elements.deleteAllBtn)
              elements.deleteAllBtn.style.display = "inline-block";
            if (elements.deleteAllBtnBottom)
              elements.deleteAllBtnBottom.style.display = "inline-block";
          } else if (this.selectedCount > 0) {
            selectedInfo.style.display = "block";
            allSelectedInfo.style.display = "none";
            selectedInfo.querySelector("#rump-selected-count").textContent =
              this.selectedCount;
            selectedInfo.querySelector("#rump-total-items").textContent =
              this.totalItems;
            banner.style.display = "block";
            if (elements.deleteAllBtn)
              elements.deleteAllBtn.style.display = "none";
            if (elements.deleteAllBtnBottom)
              elements.deleteAllBtnBottom.style.display = "none";
          } else {
            banner.style.display = "none";
            if (elements.deleteAllBtn)
              elements.deleteAllBtn.style.display = "none";
            if (elements.deleteAllBtnBottom)
              elements.deleteAllBtnBottom.style.display = "none";
            this.allSelected = false;
          }
        },

        selectAll() {
          console.log("[RUMP Bulk Actions] selectAll() method called");
          this.allSelected = true;
          // For paginated tables, we can't actually check all DOM checkboxes because
          // only the current page's checkboxes exist in the DOM. Instead, we set
          // a virtual "all selected" state that will be used by the backend operations.

          // Check all currently visible checkboxes for visual consistency
          const visibleCheckboxes = Array.from(
            document.querySelectorAll(".rump-attachment-cb")
          );
          visibleCheckboxes.forEach((cb) => (cb.checked = true));

          // Update master checkboxes
          if (elements.selectAllTop) elements.selectAllTop.checked = true;
          if (elements.selectAllBottom) elements.selectAllBottom.checked = true;

          // Update the selection count to reflect all items
          this.selectedCount = this.totalItems;

          // Update the UI to show "all selected" state
          this.updateSelectionBanner();

          console.log(
            "[RUMP Bulk Actions] Virtual selection of all",
            this.totalItems,
            "items complete"
          );
        },

        clearSelection() {
          console.log("[RUMP Bulk Actions] clearSelection() method called");
          this.allSelected = false;
          this.selectedCount = 0;

          // Uncheck all currently visible checkboxes
          const visibleCheckboxes = Array.from(
            document.querySelectorAll(".rump-attachment-cb")
          );
          visibleCheckboxes.forEach((cb) => (cb.checked = false));

          // Update master checkboxes
          if (elements.selectAllTop) elements.selectAllTop.checked = false;
          if (elements.selectAllBottom)
            elements.selectAllBottom.checked = false;

          // Update the UI
          this.updateSelectionBanner();

          console.log("[RUMP Bulk Actions] Selection cleared");
        },

        updateTrashLabels() {
          const isTrash = elements.trashSettingCheckbox?.checked || false;
          const selectedText = isTrash
            ? "Move Selected to Trash"
            : "Delete Selected";
          const allText = isTrash ? "Move ALL to Trash" : "Delete ALL";

          elements.actionTextSelected.forEach(
            (el) => (el.textContent = selectedText)
          );
          elements.actionTextAll.forEach((el) => (el.textContent = allText));
        },

        bindEvents() {
          console.log(
            "[RUMP Bulk Actions] Binding events, selectAllItemsBtn:",
            !!elements.selectAllItemsBtn
          );

          // Bind trash setting change
          if (elements.trashSettingCheckbox) {
            elements.trashSettingCheckbox.addEventListener("change", () => {
              this.updateTrashLabels();
            });
          }

          // Bind select all items button
          if (elements.selectAllItemsBtn) {
            elements.selectAllItemsBtn.addEventListener("click", (e) => {
              e.preventDefault();
              console.log("[RUMP Bulk Actions] Select all items link clicked!");
              this.selectAll();
            });
          }

          // Bind clear selection button
          if (elements.clearSelectionBtn) {
            elements.clearSelectionBtn.addEventListener("click", (e) => {
              e.preventDefault();
              console.log("[RUMP Bulk Actions] Clear selection link clicked!");
              this.clearSelection();
            });
          }

          // Bind delete all buttons
          if (elements.deleteAllBtn) {
            elements.deleteAllBtn.addEventListener("click", () => {
              handleDeleteAllAction();
            });
          }

          if (elements.deleteAllBtnBottom) {
            elements.deleteAllBtnBottom.addEventListener("click", () => {
              handleDeleteAllAction();
            });
          }
        },
      };

      /**
       * Handles changes to operation settings checkboxes (Move to Trash, Backup, etc.).
       */
      function handleSettingChange() {
        const settingName = this.name;
        const settingValue = this.checked ? 1 : 0;
        const nonce =
          rumpLocalizedData.nonces?.updateSetting || rumpLocalizedData.nonce; // Use specific nonce

        rumpFetch(
          "rump_update_setting",
          { setting: settingName, value: settingValue },
          "POST"
        )
          .then((data) => {
            console.log("Setting updated:", settingName, settingValue);
            if (settingName === "move_to_trash") {
              updateDeletionUI(this.checked);
            }
          })
          .catch((error) => {
            console.error("Error updating setting:", error);
            this.checked = !this.checked; // Revert on error
            alert(
              rumpLocalizedData.strings?.settingsUpdateFailed ||
                `Failed to update setting: ${error.message}`
            );
          });
      }

      /**
       * Updates UI elements related to deletion (warning message, button text).
       * @param {boolean} isMoveToTrashEnabled - Current state of the "Move to Trash" setting.
       */
      function updateDeletionUI(isMoveToTrashEnabled) {
        const { deletionDescription, bulkActionButtons } = elements;

        if (deletionDescription) {
          if (isMoveToTrashEnabled) {
            deletionDescription.textContent =
              rumpLocalizedData.strings?.moveToTrashDesc ||
              "Files will be moved to trash...";
            deletionDescription.classList.remove("rump-warning-text");
          } else {
            deletionDescription.textContent =
              rumpLocalizedData.strings?.permanentDeleteWarning ||
              "Warning: Files will be permanently deleted...";
            deletionDescription.classList.add("rump-warning-text");
          }
        }

        bulkActionButtons.forEach((button) => {
          const isBulk = button.id.includes("selected");
          const isSingle = button.classList.contains("rump-delete-single");

          if (isMoveToTrashEnabled) {
            button.textContent = isBulk
              ? rumpLocalizedData.strings?.moveToTrashBulk ||
                "Move Selected to Trash"
              : isSingle
              ? rumpLocalizedData.strings?.moveToTrashSingle || "Move to Trash"
              : button.textContent;
          } else {
            button.textContent = isBulk
              ? rumpLocalizedData.strings?.deleteSelectedBulk ||
                "Delete Selected"
              : isSingle
              ? rumpLocalizedData.strings?.deleteSingle || "Delete"
              : button.textContent;
          }
        });
      }

      /**
       * Sets the checked state of visible (current page) item checkboxes only.
       * @param {boolean} checked - The desired checked state.
       */
      function setPageItemCheckboxes(checked) {
        // Get only the visible checkboxes on current page
        const visibleCheckboxes = Array.from(
          document.querySelectorAll(".rump-attachment-cb")
        );

        visibleCheckboxes.forEach((cb) => (cb.checked = checked));

        // Update master checkboxes
        if (elements.selectAllTop) elements.selectAllTop.checked = checked;
        if (elements.selectAllBottom)
          elements.selectAllBottom.checked = checked;

        // Update selection banner immediately
        updateMasterCheckboxes();
      }

      /**
       * Sets the checked state of all item checkboxes and master checkboxes efficiently.
       * Uses batch processing to prevent UI blocking with large datasets.
       * @param {boolean} checked - The desired checked state.
       */
      function setAllItemCheckboxes(checked) {
        console.log(
          "[RUMP Bulk Actions] setAllItemCheckboxes called with checked:",
          checked
        );

        // Immediately update master checkboxes for instant feedback
        if (elements.selectAllTop) elements.selectAllTop.checked = checked;
        if (elements.selectAllBottom)
          elements.selectAllBottom.checked = checked;

        const checkboxes = Array.from(elements.itemCheckboxes);
        const totalCheckboxes = checkboxes.length;

        console.log(
          "[RUMP Bulk Actions] Processing",
          totalCheckboxes,
          "checkboxes"
        );

        if (totalCheckboxes === 0) {
          updateMasterCheckboxes();
          return;
        }

        // For large datasets, temporarily disable individual change listeners to prevent
        // thousands of redundant updateMasterCheckboxes calls
        let listenersDisabled = false;
        if (totalCheckboxes > 50) {
          listenersDisabled = true;
          checkboxes.forEach((cb) => {
            cb.removeEventListener("change", updateMasterCheckboxes);
          });
        }

        // Show processing indicator for large datasets
        if (totalCheckboxes > 100) {
          document.body.style.cursor = "wait";
          // Disable master checkboxes during processing to prevent conflicts
          if (elements.selectAllTop) elements.selectAllTop.disabled = true;
          if (elements.selectAllBottom)
            elements.selectAllBottom.disabled = true;
        }

        const batchSize = Math.max(
          100,
          Math.min(500, Math.ceil(totalCheckboxes / 10))
        ); // Larger batches since no event overhead
        let currentIndex = 0;

        function processBatch() {
          const endIndex = Math.min(currentIndex + batchSize, totalCheckboxes);

          // Process batch - direct property assignment (faster than setting checked)
          for (let i = currentIndex; i < endIndex; i++) {
            checkboxes[i].checked = checked;
          }

          currentIndex = endIndex;

          // Continue processing if not done
          if (currentIndex < totalCheckboxes) {
            // Use requestAnimationFrame for smooth UI updates
            requestAnimationFrame(processBatch);
          } else {
            // Processing complete - restore listeners and finalize
            if (listenersDisabled) {
              checkboxes.forEach((cb) => {
                cb.addEventListener("change", updateMasterCheckboxes);
              });
            }

            if (totalCheckboxes > 100) {
              document.body.style.cursor = "";
              // Re-enable master checkboxes
              if (elements.selectAllTop) elements.selectAllTop.disabled = false;
              if (elements.selectAllBottom)
                elements.selectAllBottom.disabled = false;
            }

            // Final update to bulk state and banner (only called once!)
            updateMasterCheckboxes();
          }
        }

        // Start batch processing
        requestAnimationFrame(processBatch);
      }

      /**
       * Updates the master checkboxes based on the state of item checkboxes.
       */
      function updateMasterCheckboxes() {
        const itemCheckboxes = document.querySelectorAll(".rump-attachment-cb");
        if (itemCheckboxes.length === 0) return; // No items

        const checkedCount = Array.from(itemCheckboxes).filter(
          (cb) => cb.checked
        ).length;
        const allChecked = checkedCount === itemCheckboxes.length;

        console.log("[RUMP Bulk Actions] Selection changed:", {
          checkedCount,
          totalItems: bulkState.totalItems,
          allChecked,
        });

        // Update bulk state
        bulkState.selectedCount = checkedCount;
        if (checkedCount === 0) {
          bulkState.allSelected = false; // Reset if nothing selected
        }
        bulkState.updateSelectionBanner();

        if (elements.selectAllTop) elements.selectAllTop.checked = allChecked;
        if (elements.selectAllBottom)
          elements.selectAllBottom.checked = allChecked;
      }

      /**
       * Show enhanced confirmation modal for delete actions
       * @param {number} itemCount - Number of items to process
       * @param {boolean} isAll - Whether this is "Delete All" or selected items
       * @returns {Promise<boolean>} - Promise resolving to true if confirmed
       */
      function showEnhancedConfirmation(itemCount, isAll = false) {
        return new Promise((resolve) => {
          const modal = elements.enhancedConfirmModal;
          if (!modal) {
            resolve(false);
            return;
          }

          const isTrash = elements.trashSettingCheckbox?.checked || false;
          const operation = isTrash ? "Move to Trash" : "Permanently Delete";
          const verb = isTrash ? "move" : "delete";
          const scope = isAll ? "ALL" : "selected";

          // Update modal content
          modal.querySelector(
            "#rump-confirm-title"
          ).textContent = `Confirm ${operation}`;
          modal.querySelector(
            "#rump-confirm-message"
          ).textContent = `Are you sure you want to ${verb} ${scope} items?`;
          modal.querySelector("#rump-confirm-count").textContent = itemCount;
          modal.querySelector("#rump-confirm-operation").textContent =
            operation;

          // Calculate total size (simplified estimate)
          const avgSize = 1024 * 1024; // 1MB average
          const totalSize = itemCount * avgSize;
          modal.querySelector("#rump-confirm-size").textContent =
            formatFileSize(totalSize);

          // Show confirmation input for large operations
          const confirmInput = modal.querySelector(".rump-confirm-input");
          const proceedBtn = modal.querySelector("#rump-proceed-confirm");

          if (itemCount > 100) {
            confirmInput.style.display = "block";
            proceedBtn.disabled = true;

            // Enable proceed button when CONFIRM is typed
            const textInput = modal.querySelector("#rump-confirm-text");
            textInput.value = "";

            const handleInput = () => {
              proceedBtn.disabled = textInput.value.toUpperCase() !== "CONFIRM";
            };

            textInput.addEventListener("input", handleInput);
            textInput.focus();
          } else {
            confirmInput.style.display = "none";
            proceedBtn.disabled = false;
          }

          modal.style.display = "block";

          // Handle proceed
          const handleProceed = () => {
            modal.style.display = "none";
            cleanup();
            resolve(true);
          };

          // Handle cancel
          const handleCancel = () => {
            modal.style.display = "none";
            cleanup();
            resolve(false);
          };

          const cleanup = () => {
            proceedBtn.removeEventListener("click", handleProceed);
            modal
              .querySelector("#rump-cancel-confirm")
              .removeEventListener("click", handleCancel);
          };

          proceedBtn.addEventListener("click", handleProceed);
          modal
            .querySelector("#rump-cancel-confirm")
            .addEventListener("click", handleCancel);
        });
      }

      /**
       * Handle Delete All action
       */
      async function handleDeleteAllAction() {
        const confirmed = await showEnhancedConfirmation(
          bulkState.totalItems,
          true
        );
        if (!confirmed) return;

        const isTrash = elements.trashSettingCheckbox?.checked || false;

        // Start batch processing
        startBatchProcess("process_all", {
          action_type: isTrash ? "trash_all" : "delete_all",
          total_items: bulkState.totalItems,
        });
      }

      /**
       * Start batch processing with progress modal
       * @param {string} action - The action to perform
       * @param {object} data - Data to send with the action
       */
      async function startBatchProcess(action, data) {
        const progressModal = elements.progressModal;
        if (!progressModal) return;

        progressModal.style.display = "block";
        progressModal.querySelector("#rump-progress-operation").textContent =
          data.action_type === "trash_all"
            ? "Moving to trash..."
            : "Permanently deleting...";

        try {
          // Call backend to start batch processing
          const result = await rumpFetch("rump_process_all_items", data);

          if (result.batch_id) {
            // Start polling for progress
            pollBatchProgress(result.batch_id);
          }
        } catch (error) {
          console.error("Error starting batch process:", error);
          progressModal.style.display = "none";
          alert("Failed to start operation: " + error.message);
        }
      }

      /**
       * Poll batch progress
       * @param {string} batchId - The batch ID to poll
       */
      async function pollBatchProgress(batchId) {
        const progressModal = elements.progressModal;
        const progressBar = progressModal.querySelector(".rump-progress-bar");
        const progressText = progressModal.querySelector("#rump-progress-text");

        const poll = async () => {
          try {
            const progress = await rumpFetch("rump_bulk_progress", {
              batch_id: batchId,
            });

            const percentage =
              progress.total > 0
                ? Math.round((progress.processed / progress.total) * 100)
                : 0;
            progressBar.style.width = percentage + "%";
            progressText.textContent = `Processing ${progress.processed} of ${progress.total} items...`;

            if (progress.status === "complete") {
              progressModal.style.display = "none";
              alert("Operation completed successfully!");
              // Use smart pagination redirect - after processing all items, go to page 1
              const currentPerPage = getPerPageFromURL();
              const currentURL = new URL(window.location);
              currentURL.searchParams.set("paged", 1); // Always go to page 1 after processing all
              currentURL.searchParams.set("per_page", currentPerPage);

              window.location.href = currentURL.toString();
            } else if (progress.status === "cancelled") {
              progressModal.style.display = "none";
              alert("Operation was cancelled.");
            } else if (progress.status === "running") {
              setTimeout(poll, 2000); // Poll every 2 seconds
            }
          } catch (error) {
            console.error("Error polling progress:", error);
            progressModal.style.display = "none";
            alert("Error during operation: " + error.message);
          }
        };

        poll();

        // Handle cancel button
        const cancelBtn = progressModal.querySelector("#rump-cancel-bulk");
        const handleCancel = async () => {
          try {
            await rumpFetch("rump_cancel_bulk", { batch_id: batchId });
          } catch (error) {
            console.error("Error cancelling:", error);
          }
          cancelBtn.removeEventListener("click", handleCancel);
        };
        cancelBtn.addEventListener("click", handleCancel);
      }

      /**
       * Format file size for display
       * @param {number} bytes - Size in bytes
       * @returns {string} - Formatted size string
       */
      function formatFileSize(bytes) {
        if (bytes === 0) return "0 Bytes";
        const k = 1024;
        const sizes = ["Bytes", "KB", "MB", "GB"];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + " " + sizes[i];
      }

      /**
       * Updates all item count displays on the page.
       * @param {number} change - The change in count (e.g., -1).
       */
      function updateItemCountDisplays(change) {
        elements.itemCountDisplays.forEach((el) => {
          // Extract number, ignoring surrounding text like " items"
          const currentMatch = el.textContent.match(/(\d+)/);
          if (currentMatch) {
            const currentCount = parseInt(currentMatch[1], 10);
            const newCount = Math.max(0, currentCount + change);
            // Replace only the number part
            el.textContent = el.textContent.replace(
              currentMatch[1],
              newCount.toLocaleString()
            );
          }
        });
        // Special handling if count reaches zero? (e.g., hide table, show message)
        // Check after update:
        const finalCountMatch =
          elements.itemCountDisplays[0]?.textContent.match(/(\d+)/);
        if (finalCountMatch && parseInt(finalCountMatch[1], 10) === 0) {
          // Maybe reload or show a "no items" message dynamically
          console.log(
            "All items processed. Consider reload or showing empty message."
          );
          // Example: document.getElementById('rump-results-form').innerHTML = '<p>All unused items have been processed.</p>';
        }
      }

      /**
       * Handles the deletion process for selected attachments (single or bulk).
       * @param {string[]} attachmentIds - Array of attachment IDs to delete.
       */
      async function handleDeleteAction(attachmentIds) {
        if (!attachmentIds || attachmentIds.length === 0) {
          alert(
            rumpLocalizedData.strings?.noItemsSelected ||
              "Please select items first."
          );
          return;
        }

        const isTrash = elements.trashSettingCheckbox
          ? elements.trashSettingCheckbox.checked
          : false;
        let confirmMessage = isTrash
          ? rumpLocalizedData.strings?.confirmMoveToTrash ||
            "Move %d item(s) to trash?"
          : rumpLocalizedData.strings?.confirmPermanentDelete ||
            "Permanently delete %d item(s)?";
        confirmMessage = confirmMessage.replace("%d", attachmentIds.length);

        if (!confirm(confirmMessage)) {
          return;
        }

        // Add visual indicator (e.g., disable buttons, overlay)
        document.body.classList.add("rump-processing"); // Add a class for global styling

        const rowsToDelete = {};
        attachmentIds.forEach((id) => {
          // Find row by data-id on button or checkbox value
          const row = document
            .querySelector(`input[value="${id}"]`)
            ?.closest("tr");
          if (row) {
            rowsToDelete[id] = row;
            row.classList.add("rump-deleting"); // Style the row being deleted
          }
        });

        try {
          const nonce =
            rumpLocalizedData.nonces?.deleteMedia || rumpLocalizedData.nonce; // Use specific nonce
          // Use a single backend action for both trash/delete
          const data = await rumpFetch(
            "rump_delete_media",
            {
              attachment_ids: attachmentIds, // Send as array
              move_to_trash: isTrash ? 1 : 0,
              current_page: getCurrentPageFromURL(), // Send current page info for smart pagination
              per_page: getPerPageFromURL(), // Send per_page info for smart pagination
            },
            "POST"
          );

          // Correctly get the processed count from the response
          let processedCount = data.deleted || 0;
          let errors = data.errors || []; // Keep error handling if backend ever sends it

          // Attempt to get successfully processed IDs if the backend provides them,
          // otherwise, we can't specifically remove rows by ID if only a count is given.
          // For now, the row removal logic might not work as expected if processed_ids is not sent.
          // This change primarily focuses on fixing the alert message.
          let successfullyProcessedIds = data.processed_ids || [];

          // Remove rows visually
          successfullyProcessedIds.forEach((id) => {
            const row = rowsToDelete[id];
            if (row) {
              row.style.transition = "opacity 0.5s ease-out";
              row.style.opacity = "0";
              setTimeout(() => row.remove(), 500);
            }
          });

          // Update count after successful deletions
          if (processedCount > 0) {
            updateItemCountDisplays(-processedCount);
          }

          // Handle errors display (restore rows, show messages)
          errors.forEach((err) => {
            console.error(`Failed to process ID ${err.id}: ${err.message}`);
            const row = rowsToDelete[err.id];
            if (row) {
              row.classList.remove("rump-deleting"); // Remove processing style
              row.classList.add("rump-delete-error"); // Maybe add error style?
            }
          });

          // Show summary message
          setTimeout(() => {
            let message = isTrash
              ? rumpLocalizedData.strings?.trashSuccess ||
                "%d item(s) moved to trash."
              : rumpLocalizedData.strings?.deleteSuccess ||
                "%d item(s) permanently deleted.";
            message = message.replace("%d", processedCount);

            if (errors.length > 0) {
              message += `\n${errors.length} item(s) could not be processed. Check logs.`;
            }
            alert(message);

            // Use smart pagination redirect after successful operations
            if (processedCount > 0) {
              const redirectPage = data.redirect_page || 1; // Use server-calculated page
              const currentPerPage = getPerPageFromURL();

              // Build redirect URL with correct page
              const currentURL = new URL(window.location);
              currentURL.searchParams.set("paged", redirectPage);
              currentURL.searchParams.set("per_page", currentPerPage);

              window.location.href = currentURL.toString();
            }
          }, 600); // Delay for UI updates
        } catch (error) {
          console.error("Deletion request failed:", error);
          alert(
            rumpLocalizedData.strings?.deleteError ||
              `An error occurred: ${error.message}`
          );
          // Restore UI for failed rows
          Object.values(rowsToDelete).forEach((row) =>
            row.classList.remove("rump-deleting")
          );
        } finally {
          document.body.classList.remove("rump-processing"); // Remove global processing indicator
          // Uncheck master checkboxes after operation
          if (elements.selectAllTop) elements.selectAllTop.checked = false;
          if (elements.selectAllBottom)
            elements.selectAllBottom.checked = false;
        }
      }

      /**
       * Get current page number from URL
       * @returns {number} Current page number
       */
      function getCurrentPageFromURL() {
        const urlParams = new URLSearchParams(window.location.search);
        return parseInt(urlParams.get("paged")) || 1;
      }

      /**
       * Get per_page value from URL
       * @returns {number} Items per page
       */
      function getPerPageFromURL() {
        const urlParams = new URLSearchParams(window.location.search);
        return parseInt(urlParams.get("per_page")) || 100;
      }

      // --- Attach Event Listeners ---

      // Settings Checkboxes
      elements.settingCheckboxes.forEach((checkbox) => {
        checkbox.addEventListener("change", handleSettingChange);
      });

      // Select/Deselect All Buttons
      if (elements.selectAllBtnTop)
        elements.selectAllBtnTop.addEventListener("click", (e) => {
          e.preventDefault();
          setPageItemCheckboxes(true);
        });
      if (elements.selectAllBtnBottom)
        elements.selectAllBtnBottom.addEventListener("click", (e) => {
          e.preventDefault();
          setPageItemCheckboxes(true);
        });
      if (elements.deselectAllBtnTop)
        elements.deselectAllBtnTop.addEventListener("click", (e) => {
          e.preventDefault();
          setPageItemCheckboxes(false);
        });
      if (elements.deselectAllBtnBottom)
        elements.deselectAllBtnBottom.addEventListener("click", (e) => {
          e.preventDefault();
          setPageItemCheckboxes(false);
        });

      // Master Checkboxes
      if (elements.selectAllTop)
        elements.selectAllTop.addEventListener("change", (e) => {
          setPageItemCheckboxes(e.target.checked);
        });
      if (elements.selectAllBottom)
        elements.selectAllBottom.addEventListener("change", (e) => {
          setPageItemCheckboxes(e.target.checked);
        });

      // Item Checkboxes (update master state) — delegation for AJAX-refreshed rows
      if (elements.resultsTableBody) {
        elements.resultsTableBody.addEventListener("change", (e) => {
          if (e.target.classList.contains("rump-attachment-cb")) {
            updateMasterCheckboxes();
          }
        });
      }

      document.addEventListener("rump:results-table-updated", () => {
        if (elements.selectAllTop) elements.selectAllTop.checked = false;
        if (elements.selectAllBottom) elements.selectAllBottom.checked = false;
        bulkState.clearSelection();
      });

      // Bulk Delete Buttons
      if (elements.bulkDeleteBtnTop)
        elements.bulkDeleteBtnTop.addEventListener("click", (e) => {
          e.preventDefault();
          const selectedIds = Array.from(
            document.querySelectorAll(".rump-attachment-cb")
          )
            .filter((cb) => cb.checked)
            .map((cb) => cb.value);
          handleDeleteAction(selectedIds);
        });
      if (elements.bulkDeleteBtnBottom)
        elements.bulkDeleteBtnBottom.addEventListener("click", (e) => {
          e.preventDefault();
          const selectedIds = Array.from(
            document.querySelectorAll(".rump-attachment-cb")
          )
            .filter((cb) => cb.checked)
            .map((cb) => cb.value);
          handleDeleteAction(selectedIds);
        });

      // Single Delete Buttons (Event Delegation on Table Body)
      if (elements.resultsTableBody) {
        elements.resultsTableBody.addEventListener("click", (e) => {
          if (e.target.classList.contains("rump-delete-single")) {
            e.preventDefault();
            const id = e.target.getAttribute("data-id");
            if (id) {
              handleDeleteAction([id]);
            }
          }
        });
      }

      // --- Initial UI Setup ---
      updateMasterCheckboxes(); // Set initial state of master checkboxes
      updateDeletionUI(
        elements.trashSettingCheckbox
          ? elements.trashSettingCheckbox.checked
          : false
      ); // Set initial button text/warnings

      // Initialize bulk state
      console.log("[RUMP Bulk Actions] About to initialize bulk state...");
      bulkState.init();
      console.log("[RUMP Bulk Actions] Bulk state initialized successfully!");
    }

    // --- Run Initialization ---
    // Use DOMContentLoaded to ensure all elements are available
    initResultsPage();
  }); // End DOMContentLoaded
})(); // End IIFE
