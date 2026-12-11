/**
 * Handles Stats Display and Verification on the RUMP Media Breakdown page.
 *
 * - Renders the usage breakdown pie chart using Chart.js.
 * - Handles click-to-verify interactions for statistics.
 * - Manages the verification modal display and sample loading.
 */
// import UnusedMediaHandler from './unused-media-handler.js'; // Ensure path is correct
import UnusedMediaHandler from "@rump/unused-media-handler"; // UPDATED import statement

document.addEventListener("DOMContentLoaded", () => {
  // --- Constants & Global Elements ---
  const AJAX_ACTION_VERIFY = "rump_verify_statistic";
  const AJAX_ACTION_EXPORT = "rump_export_verification_report";
  const chartCanvas = document.getElementById("rump-usage-chart");
  const verificationModal = document.getElementById("rump-verification-modal");
  const sampleTemplate = document.getElementById("rump-sample-card-template");
  const clickableStats = document.querySelectorAll(".rump-stat-clickable");
  const closeModalBtn = document.querySelector(".rump-modal-close");
  const verifyMoreBtn = document.getElementById("rump-verify-more");
  const exportReportBtn = document.getElementById("rump-export-report");

  // --- State Variables ---
  let currentFetchController = null; // Controller for cancellable fetch
  let unusedMediaHandler = null; // ADDED for the new handler
  let SERVER_BATCH_SIZE = 20; // Default, will be updated from localized data

  // --- !!! EXIT EARLY if essential elements are not found (we are not on the Breakdown page) !!! ---
  if (!chartCanvas && !verificationModal) {
    // console.log('Essential elements (#rump-usage-chart, #rump-verification-modal) not found. Assuming not on Media Breakdown page.');
    return;
  }
  // --- END EARLY EXIT CHECK ---

  console.log("Initializing RUMP Stats Display & Verification...");

  // --- Check Dependencies & Localized Data ---
  if (
    typeof rumpLocalizedData === "undefined" ||
    !rumpLocalizedData.stats ||
    !rumpLocalizedData.strings ||
    !rumpLocalizedData.nonces ||
    !rumpLocalizedData.ajax_url
  ) {
    console.error(
      "Localized data (rumpLocalizedData) not found or incomplete. Verification/Chart functionality may fail."
    );
    // Don't return completely, chart might still work if canvas exists
  }

  // Update batch size from localized data if available
  if (rumpLocalizedData && rumpLocalizedData.batch_size) {
    SERVER_BATCH_SIZE = parseInt(rumpLocalizedData.batch_size, 10) || 20;
  }

  // --- Chart Rendering (if canvas exists) ---
  if (chartCanvas) {
    renderChart();
  } else {
    console.log("RUMP Usage Chart canvas not found, skipping chart rendering.");
  }

  // --- Initialize Verification Interactions (if modal exists) ---
  if (verificationModal && sampleTemplate) {
    initializeVerificationInteractions();
  } else {
    console.error(
      "Verification modal or sample template not found. Verification disabled."
    );
  }

  // Add event delegation for copy buttons
  document.addEventListener("click", function (e) {
    if (e.target.closest(".rump-copy-query-btn")) {
      e.preventDefault();
      const button = e.target.closest(".rump-copy-query-btn");
      const query = button.getAttribute("data-query");
      if (query) {
        copyQueryToClipboard(query);
      }
    }
  });

  // Add CSS animations for copy feedback
  const style = document.createElement("style");
  style.textContent = `
    @keyframes slideInRight {
      from { transform: translateX(100%); opacity: 0; }
      to { transform: translateX(0); opacity: 1; }
    }
    @keyframes fadeOut {
      from { opacity: 1; }
      to { opacity: 0; }
    }
  `;
  document.head.appendChild(style);

  // ==========================================
  // CHART FUNCTIONS
  // ==========================================

  /**
   * Renders the pie chart using Chart.js.
   */
  function renderChart() {
    if (typeof Chart === "undefined") {
      console.error("Chart.js library not found.");
      return;
    }
    // Ensure chart config data is available
    if (
      !rumpLocalizedData ||
      !rumpLocalizedData.chartConfig ||
      !rumpLocalizedData.chartConfig.labels ||
      !rumpLocalizedData.chartConfig.data
    ) {
      console.error(
        "Cannot render chart: Missing or incomplete chartConfig data."
      );
      return;
    }

    const ctx = chartCanvas.getContext("2d");
    const labels = rumpLocalizedData.chartConfig.labels;
    const data = rumpLocalizedData.chartConfig.data;

    // Generate dynamic background colors
    const dynamicBackgroundColors = generateChartColors(data.length);

    const chartData = {
      labels: labels,
      datasets: [
        {
          data: data,
          backgroundColor: dynamicBackgroundColors,
          borderColor: "#ffffff",
          borderWidth: 1,
        },
      ],
    };

    const chartConfig = {
      type: "pie",
      data: chartData,
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: "right",
            labels: {
              color: "#333",
              font: {
                size: 14,
              },
            },
          },
          tooltip: {
            callbacks: {
              label: function (context) {
                const label = context.label || "";
                const value = context.parsed || 0;
                const dataset = context.dataset;
                const total = dataset.data.reduce(
                  (acc, current) => acc + current,
                  0
                );
                const percentage =
                  total > 0 ? Math.round((value / total) * 100) : 0;
                return `${label}: ${value} (${percentage}%)`;
              },
            },
          },
        },
      },
    };

    try {
      new Chart(ctx, chartConfig);
      console.log("RUMP Usage Chart rendered successfully.");
    } catch (error) {
      console.error("Error rendering RUMP Usage Chart:", error);
    }
  }

  /**
   * Generates an array of distinct colors for the chart.
   * @param {number} count Number of colors needed.
   * @returns {string[]} Array of color hex strings.
   */
  function generateChartColors(count) {
    // Base colors - feel free to customize this palette
    const baseColors = [
      "#4e73df",
      "#1cc88a",
      "#36b9cc",
      "#f6c23e",
      "#e74a3b",
      "#8e44ad",
      "#fd7e14",
      "#858796",
      "#5a5c69",
      "#e3e6f0",
      // Add more if needed, or implement a more sophisticated generator
      "#20c997",
      "#6610f2",
      "#d63384",
    ];
    const colors = [];
    for (let i = 0; i < count; i++) {
      colors.push(baseColors[i % baseColors.length]); // Cycle through base colors
    }
    return colors;
  }

  // ==========================================
  // VERIFICATION FUNCTIONS
  // ==========================================

  /**
   * Sets up event listeners for verification interactions.
   */
  function initializeVerificationInteractions() {
    // Clickable stats
    if (clickableStats.length > 0) {
      clickableStats.forEach((statElement) => {
        statElement.addEventListener("click", function (e) {
          e.preventDefault();
          const statType = this.getAttribute("data-stat-type");
          verifyStatistic(statType);
        });
        // Add hover effect
        statElement.addEventListener("mouseenter", function () {
          this.setAttribute(
            "title",
            rumpLocalizedData?.strings?.clickToVerify || "Click to verify"
          );
        });
      });
    }

    // Close modal button
    if (closeModalBtn) {
      closeModalBtn.addEventListener("click", (e) => {
        e.preventDefault();
        closeVerificationModal();
      });
    }

    // Close when clicking outside modal
    if (verificationModal) {
      window.addEventListener("click", (e) => {
        if (e.target === verificationModal) {
          closeVerificationModal();
        }
      });
    }

    // Verify More button
    if (verifyMoreBtn) {
      verifyMoreBtn.addEventListener("click", (e) => {
        e.preventDefault();
        const statType = verifyMoreBtn.getAttribute("data-stat-type");
        loadMoreSamples(statType);
      });
    }

    // Export Report button
    if (exportReportBtn) {
      exportReportBtn.addEventListener("click", (e) => {
        e.preventDefault();
        const statType = exportReportBtn.getAttribute("data-stat-type");
        exportVerificationReport(statType);
      });
    }
  }

  /**
   * Verify a statistic by fetching and displaying sample data.
   *
   * @param {string} statType - The type of statistic to verify.
   */
  function verifyStatistic(statType) {
    if (statType) {
      showVerificationModal(statType);
      fetchVerificationSamples(statType);
    }
  }

  /**
   * Show the verification modal and set initial state.
   *
   * @param {string} statType - The type of statistic being verified.
   */
  function showVerificationModal(statType) {
    if (!verificationModal) return;

    // Prevent body scroll and preserve scrollbar space to avoid layout shift
    const scrollBarWidth =
      window.innerWidth - document.documentElement.clientWidth;
    document.body.style.paddingRight = scrollBarWidth + "px";
    document.body.style.overflow = "hidden";

    // Reset state
    unusedMediaHandler = null; // Reset handler
    abortCurrentFetch(); // Cancel any previous fetch

    // Set modal title
    const modalTitle = verificationModal.querySelector(".rump-modal-title");
    if (modalTitle) {
      modalTitle.textContent = getStatTypeTitle(statType);
    }

    // Set loading state
    const modalContent = verificationModal.querySelector(
      ".rump-modal-content-inner"
    );
    if (modalContent) {
      modalContent.innerHTML = `<div class="rump-loading"><span class="spinner is-active"></span> ${
        rumpLocalizedData?.strings?.loadingData || "Loading samples..."
      }</div>`;
    }

    // Set data attributes on buttons
    if (verifyMoreBtn) {
      verifyMoreBtn.setAttribute("data-stat-type", statType);
      verifyMoreBtn.style.display = "none"; // Hide initially
    }
    if (exportReportBtn) {
      exportReportBtn.setAttribute("data-stat-type", statType);
    }

    verificationModal.style.display = "block";
    document.body.classList.add("modal-open"); // Optional: disable body scroll
  }

  /**
   * Close the verification modal.
   */
  function closeVerificationModal() {
    if (!verificationModal) return;

    // Restore body scroll
    document.body.style.paddingRight = "";
    document.body.style.overflow = "";

    abortCurrentFetch();
    verificationModal.style.display = "none";
    document.body.classList.remove("modal-open");
  }

  /**
   * Aborts the current fetch request if one is active.
   */
  function abortCurrentFetch() {
    if (currentFetchController) {
      currentFetchController.abort();
      currentFetchController = null;
      console.log("Verification fetch aborted.");
    }
  }

  /**
   * Get a human-readable title for a stat type.
   *
   * @param {string} statType - The stat type identifier.
   * @return {string} The human-readable title.
   */
  function getStatTypeTitle(statType) {
    // Consider using localized strings if available
    const titles = {
      featured_images: "Featured Images",
      embedded_in_content: "Embedded in Content",
      attached_to_content: "Attached to Content",
      in_custom_fields: "In Custom Fields",
      acf_images: "ACF Fields",
      in_taxonomies: "In Taxonomies",
      in_widgets: "In Widgets",
      in_menus: "In Menus",
      unused: "Unused Images",
    };
    return titles[statType] || "Media Usage Verification";
  }

  /**
   * Fetch verification samples via AJAX.
   *
   * @param {string} statType - The type of statistic.
   * @param {number} [offset=0] - Optional offset (for non-unused pagination).
   */
  function fetchVerificationSamples(statType, offset = 0) {
    abortCurrentFetch(); // Abort previous request
    currentFetchController = new AbortController();
    const signal = currentFetchController.signal;

    const formData = new FormData();
    formData.append("action", AJAX_ACTION_VERIFY);
    formData.append("nonce", rumpLocalizedData.nonces.verifyStatistic);
    formData.append("stat_type", statType);

    if (statType !== "unused") {
      formData.append("offset", offset);
      formData.append("limit", SERVER_BATCH_SIZE);
    } else {
      // For "unused", we request ALL items. The server should return everything.
      // The UnusedMediaHandler will then manage client-side batching.
      // We can send offset 0 and a very large limit, or rely on server to send all for 'unused'.
      // Let's assume server sends all if statType is 'unused' and no limit is specified,
      // or PHP side Unused_Verifier::get_samples sends all if $limit is high.
      // For now, sending offset 0, limit can be omitted or set high by server.
      formData.append("offset", 0);
      // Consider adding a specific high limit if server doesn't default to all for 'unused'
      // formData.append("limit", 10000); // Example large limit
    }

    // Set loading indicator within modal content
    const modalContent = verificationModal?.querySelector(
      ".rump-modal-content-inner"
    );
    if (modalContent && !modalContent.querySelector(".rump-loading")) {
      modalContent.innerHTML = `<div class="rump-loading"><span class="spinner is-active"></span> ${
        rumpLocalizedData?.strings?.loadingData || "Loading samples..."
      }</div>`;
    }

    fetch(rumpLocalizedData.ajax_url, {
      method: "POST",
      credentials: "same-origin",
      body: formData,
      signal: signal,
    })
      .then((response) => {
        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
      })
      .then((data) => {
        if (data.success) {
          if (statType === "unused") {
            // Initialize the UnusedMediaHandler with all samples
            unusedMediaHandler = new UnusedMediaHandler(
              data.data.samples || [],
              SERVER_BATCH_SIZE
            );
            displayInitialUnusedBatch(statType, data.data); // Pass server response data
          } else {
            displayVerificationResults(data.data, statType, offset > 0);
          }
        } else {
          displayVerificationError(
            data.data.message ||
              rumpLocalizedData?.strings?.verifyError ||
              "Verification failed",
            statType
          );
        }
      })
      .catch((error) => {
        if (error.name === "AbortError") {
          console.log("Fetch aborted successfully.");
        } else {
          console.error("Verification fetch error:", error);
          displayVerificationError(
            rumpLocalizedData?.strings?.ajaxError ||
              "Failed to fetch verification data.",
            statType
          );
        }
      })
      .finally(() => {
        // Remove loading indicator only if fetch wasn't aborted immediately
        if (!signal.aborted) {
          const loadingEl = modalContent?.querySelector(".rump-loading");
          if (loadingEl) loadingEl.remove();
        }
        currentFetchController = null;
      });
  }

  /**
   * Displays the initial batch of unused items using the UnusedMediaHandler.
   * @param {string} statType - The statistic type (should be "unused").
   * @param {object} serverData - The server response data containing query_info and confidence.
   */
  function displayInitialUnusedBatch(statType, serverData) {
    if (!unusedMediaHandler) {
      displayVerificationError(
        "Unused media handler not initialized.",
        statType
      );
      return;
    }

    const batch = unusedMediaHandler.getNextBatch();
    const totalCount = unusedMediaHandler.getTotalCount();

    const displayData = {
      samples: batch,
      total_count: totalCount,
      query_info:
        serverData.query_info ||
        `Showing ${batch.length} of ${totalCount} unused items (randomized).`,
      confidence: serverData.confidence || 100,
      description: `Showing ${batch.length} of ${totalCount} unused items (randomized).`, // Separate description
    };

    displayVerificationResults(displayData, statType, false); // false for append, it's the first display

    // Update "Load More" button state
    if (verifyMoreBtn) {
      verifyMoreBtn.style.display = unusedMediaHandler.hasMore()
        ? "inline-block"
        : "none";
      // data-offset attribute is not strictly needed for unused anymore as handler manages it
    }
  }

  /**
   * Simple SQL formatter - removes excessive whitespace and empty lines.
   *
   * @param {string} query - Raw SQL query string.
   * @return {string} Formatted SQL query.
   */
  function formatSQLQuery(query) {
    if (!query) return "";
    return query
      .split("\n")
      .map((line) => line.trim())
      .filter((line) => line.length > 0)
      .join("\n");
  }

  /**
   * Copy query to clipboard with UI feedback.
   *
   * @param {string} query - SQL query to copy.
   */
  function copyQueryToClipboard(query) {
    const formattedQuery = formatSQLQuery(query);
    navigator.clipboard
      .writeText(formattedQuery)
      .then(() => showCopySuccess())
      .catch(() => showCopyError());
  }

  /**
   * Show success feedback for copy operation.
   */
  function showCopySuccess() {
    showCopyFeedback("✓ Query copied to clipboard!", "success");
  }

  /**
   * Show error feedback for copy operation.
   */
  function showCopyError() {
    showCopyFeedback(
      "✗ Copy failed - please select and copy manually",
      "error"
    );
  }

  /**
   * Show copy feedback in the UI.
   *
   * @param {string} message - Feedback message.
   * @param {string} type - Type of feedback ('success' or 'error').
   */
  function showCopyFeedback(message, type) {
    // Remove any existing feedback
    const existingFeedback = document.querySelector(".rump-copy-feedback");
    if (existingFeedback) {
      existingFeedback.remove();
    }

    // Create feedback element
    const feedback = document.createElement("div");
    feedback.className = "rump-copy-feedback";
    feedback.textContent = message;

    const bgColor = type === "success" ? "#4CAF50" : "#f44336";
    feedback.style.cssText = `
      position: fixed;
      top: 20px;
      right: 20px;
      background: ${bgColor};
      color: white;
      padding: 12px 16px;
      border-radius: 4px;
      z-index: 999999;
      font-size: 14px;
      box-shadow: 0 2px 8px rgba(0,0,0,0.3);
      animation: slideInRight 0.3s ease-out;
    `;

    document.body.appendChild(feedback);

    // Auto-remove after 3 seconds
    setTimeout(() => {
      if (feedback.parentNode) {
        feedback.style.animation = "fadeOut 0.3s ease-out";
        setTimeout(() => feedback.remove(), 300);
      }
    }, 3000);
  }

  /**
   * Display verification results in the modal.
   *
   * @param {object} data - Verification data from AJAX or client-side processing.
   * @param {string} statType - The statistic type.
   * @param {boolean} [append=false] - Whether to append or replace content.
   */
  function displayVerificationResults(data, statType, append = false) {
    const container = verificationModal?.querySelector(
      ".rump-modal-content-inner"
    );
    if (!container) return;

    // Handle initial empty state
    if (!append && (!data.samples || data.samples.length === 0)) {
      container.innerHTML = `<div class="rump-info">${
        data.query_info || "No samples found for this category."
      }</div>`;
      if (verifyMoreBtn) verifyMoreBtn.style.display = "none";
      return;
    }

    let samplesContainer = container.querySelector(
      ".rump-verification-samples"
    );
    if (!append || !samplesContainer) {
      container.innerHTML = ""; // Clear for non-append or if container missing

      // Add confidence badge and technical details section (and not appending)
      if (!append) {
        const confidenceSection = document.createElement("div");
        confidenceSection.className = "rump-verification-header";

        // Create confidence badge with inline toggle
        const confidenceBadge = document.createElement("div");
        confidenceBadge.className = "rump-confidence-badge";
        confidenceBadge.innerHTML = `
          <div class="rump-confidence-info">
            <span class="rump-confidence-score">${data.confidence || 0}%</span>
            <span class="rump-confidence-label">${
              rumpLocalizedData?.strings?.confidenceLabel || "Confidence"
            }</span>
          </div>
          <button type="button" class="rump-technical-btn" aria-expanded="false">
            <span class="dashicons dashicons-info"></span>
            Technical Details
          </button>
        `;

        // Create collapsible technical details
        const technicalDetails = document.createElement("div");
        technicalDetails.className = "rump-technical-details";
        technicalDetails.style.display = "none";
        technicalDetails.innerHTML = `
          <div class="rump-technical-explanation">
            <strong>How this statistic was calculated:</strong>
            <p>This data comes from querying the WordPress database to find media files used in this category. The confidence score reflects how reliable this detection method is.</p>
          </div>
          ${
            data.query_info
              ? `
          <div class="rump-query-info">
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
              <strong>Database Query:</strong>
              <button type="button" class="rump-copy-query-btn" data-query="${
                data.query_info
              }" title="Copy query to clipboard">
                <span class="dashicons dashicons-clipboard"></span>
                Copy
              </button>
            </div>
            <pre><code>${formatSQLQuery(data.query_info)}</code></pre>
          </div>
          `
              : ""
          }
        `;

        // Add click handler for toggle
        const toggleBtn = confidenceBadge.querySelector(".rump-technical-btn");
        toggleBtn.addEventListener("click", function (e) {
          e.preventDefault(); // Prevent default action
          e.stopPropagation(); // Prevent event bubbling that causes sidePanelUtil.js errors
          e.stopImmediatePropagation(); // Prevent other handlers on this element

          try {
            const isExpanded = this.getAttribute("aria-expanded") === "true";

            if (isExpanded) {
              technicalDetails.style.display = "none";
              this.setAttribute("aria-expanded", "false");
              this.innerHTML =
                '<span class="dashicons dashicons-info"></span> Technical Details';
            } else {
              technicalDetails.style.display = "block";
              this.setAttribute("aria-expanded", "true");
              this.innerHTML =
                '<span class="dashicons dashicons-hidden"></span> Hide Technical Details';
            }
          } catch (error) {
            console.error("Technical Details toggle error:", error);
          }
        });

        confidenceSection.appendChild(confidenceBadge);
        confidenceSection.appendChild(technicalDetails);
        container.appendChild(confidenceSection);
      }

      samplesContainer = document.createElement("div");
      samplesContainer.className = "rump-verification-samples";
      container.appendChild(samplesContainer);
    }

    // Add the samples
    data.samples.forEach((sample) => {
      const sampleElement = createSampleElement(sample, statType);
      samplesContainer.appendChild(sampleElement);
    });

    // Scroll to new batch if appending
    if (append && samplesContainer.children.length > data.samples.length) {
      const firstNewSampleIndex =
        samplesContainer.children.length - data.samples.length;
      samplesContainer.children[firstNewSampleIndex]?.scrollIntoView({
        behavior: "smooth",
        block: "start",
      });
    }

    // Update verify more button state
    let hasMoreItems = false;
    if (statType === "unused") {
      // Use the handler to check if more items are available
      hasMoreItems = unusedMediaHandler ? unusedMediaHandler.hasMore() : false;
    } else {
      hasMoreItems = data.has_more;
    }
    if (verifyMoreBtn) {
      verifyMoreBtn.style.display = hasMoreItems ? "inline-block" : "none";
      if (hasMoreItems && statType !== "unused") {
        // Update offset for next AJAX load
        const currentOffset = parseInt(
          verifyMoreBtn.getAttribute("data-offset") || "0",
          10
        );
        verifyMoreBtn.setAttribute(
          "data-offset",
          currentOffset + (data.samples?.length || 0)
        );
      }
    }

    container.setAttribute("data-stat-type", statType);
  }

  /**
   * Create a sample element using the template.
   *
   * @param {object} sample - Sample data.
   * @param {string} statType - Statistic type.
   * @return {DocumentFragment} Populated sample element fragment.
   */
  function createSampleElement(sample, statType) {
    if (!sampleTemplate) {
      console.error("Sample card template not found!");
      return document.createDocumentFragment();
    }

    const sampleElFragment = sampleTemplate.content.cloneNode(true);
    const sampleEl = sampleElFragment.querySelector(
      ".rump-verification-sample"
    );

    // Thumbnail
    const imgEl = sampleEl.querySelector(".rump-sample-image");
    const noThumbEl = sampleEl.querySelector(".rump-no-thumbnail");
    if (sample.thumbnailUrl) {
      imgEl.src = sample.thumbnailUrl;
      imgEl.alt = sample.title || "Verification Sample";
      noThumbEl.style.display = "none";
      imgEl.style.display = "";
    } else {
      imgEl.style.display = "none";
      noThumbEl.style.display = "";
    }

    // Details
    const titleEl = sampleEl.querySelector(".rump-sample-title");
    if (titleEl) titleEl.textContent = sample.title || "Untitled";

    const idEl = sampleEl.querySelector(".rump-sample-id");
    if (idEl) idEl.textContent = `ID: ${sample.id}`;

    // Usage Details
    const usageLabelEl = sampleEl.querySelector(".rump-usage-label");
    if (
      usageLabelEl &&
      sample.usageDetails &&
      typeof sample.usageDetails.usage_context === "string" &&
      sample.usageDetails.usage_context.trim() !== ""
    ) {
      usageLabelEl.textContent = sample.usageDetails.usage_context;
    } else if (usageLabelEl) {
      usageLabelEl.innerHTML =
        '<span class="dashicons dashicons-warning"></span> Usage Context Unavailable';
    }

    const usageListEl = sampleEl.querySelector(".rump-usage-list");
    // STRICTLY access usageItems from sample.usageDetails if it exists and is an array
    const itemsToDisplay =
      sample.usageDetails && Array.isArray(sample.usageDetails.usageItems)
        ? sample.usageDetails.usageItems
        : []; // Default to empty array if not found in the expected place

    if (usageListEl && itemsToDisplay.length > 0) {
      usageListEl.innerHTML = ""; // Clear placeholders
      itemsToDisplay.forEach((item) => {
        const li = document.createElement("li");

        let titleHtml = item.title || "Untitled";
        // Ensure item.permalink is a string and not empty before creating a link
        if (
          item.permalink &&
          typeof item.permalink === "string" &&
          item.permalink.trim() !== ""
        ) {
          titleHtml = `<a href="${
            item.permalink
          }" target="_blank" title="View '${item.title || "item"}' on site">${
            item.title || "Untitled"
          }</a>`;
        }

        let editIconHtml = "";
        // Ensure item.edit_url is a string and not empty before creating a link
        // Also ensure item.type and item.title are available for the title attribute
        if (
          item.edit_url &&
          typeof item.edit_url === "string" &&
          item.edit_url.trim() !== ""
        ) {
          const itemType = item.type || "item";
          const itemTitle = item.title || "";
          const titleAttribute = `Edit ${itemType} '${itemTitle}'`.replace(
            /'\s*'$/,
            "'"
          ); // Clean up potential trailing space if title is empty

          editIconHtml = ` <a href="${item.edit_url}" target="_blank" class="rump-view-icon-link" title="${titleAttribute}"><span class="dashicons dashicons-edit"></span></a>`;
        } else {
          // Show warning icon for missing edit URLs (potential orphaned posts)
          const itemType = item.type || "item";
          const itemTitle = item.title || "";
          const warningTitle =
            `Cannot edit ${itemType} '${itemTitle}' - may be orphaned or unsupported post type`.replace(
              /'\s*'$/,
              "'"
            );

          editIconHtml = ` <span class="rump-warning-icon-link" title="${warningTitle}" style="color: #d63638; cursor: help;"><span class="dashicons dashicons-warning"></span></span>`;
        }

        li.innerHTML = `${titleHtml}${editIconHtml}`;
        usageListEl.appendChild(li);
      });
    } else if (usageListEl) {
      // If itemsToDisplay is empty, show message with warning icon
      usageListEl.innerHTML =
        '<li><span class="dashicons dashicons-warning"></span> No specific usage details found.</li>';
    }

    // Set the banner using bannerText from server
    sampleEl.setAttribute("data-post-type", sample.bannerText || "UNKNOWN");

    // Attachment Edit Link
    const editLinkWrapper = sampleEl.querySelector(".rump-view-link-wrapper");
    const editLinkEl = sampleEl.querySelector(".rump-edit-link");
    if (editLinkWrapper && editLinkEl) {
      if (sample.editUrl) {
        editLinkEl.href = sample.editUrl;
        editLinkWrapper.style.display = "";
      } else {
        editLinkWrapper.style.display = "none";
      }
    }

    return sampleElFragment;
  }

  /**
   * Display an error message in the modal.
   *
   * @param {string} message - Error message.
   * @param {string} statType - Statistic type.
   */
  function displayVerificationError(message, statType) {
    const container = verificationModal?.querySelector(
      ".rump-modal-content-inner"
    );
    if (!container) return;
    container.innerHTML = `<div class="notice notice-error inline"><p>${message}</p></div>`;
  }

  /**
   * Load more samples.
   *
   * @param {string} statType - Statistic type.
   */
  function loadMoreSamples(statType) {
    if (!statType) return;
    if (statType === "unused") {
      // Use UnusedMediaHandler to get next batch
      if (unusedMediaHandler) {
        const batch = unusedMediaHandler.getNextBatch();
        if (batch.length > 0) {
          const displayData = {
            samples: batch,
            total_count: unusedMediaHandler.getTotalCount(),
            // query_info: null, // Not typically shown for subsequent loads
            confidence: 100,
          };
          displayVerificationResults(displayData, statType, true); // true to append
        }
        // Update "Load More" button state
        if (verifyMoreBtn) {
          verifyMoreBtn.style.display = unusedMediaHandler.hasMore()
            ? "inline-block"
            : "none";
        }
      } else {
        console.error(
          "UnusedMediaHandler not initialized for loadMoreSamples."
        );
      }
    } else {
      const offset = parseInt(
        verifyMoreBtn?.getAttribute("data-offset") || "0",
        10
      );
      fetchVerificationSamples(statType, offset);
    }
  }

  /**
   * Export verification report via AJAX.
   *
   * @param {string} statType - Statistic type.
   */
  function exportVerificationReport(statType) {
    if (!statType) return;

    const exportButton = document.getElementById("rump-export-report");
    if (exportButton) {
      exportButton.disabled = true;
      exportButton.textContent =
        rumpLocalizedData?.strings?.processing || "Processing...";
    }

    const formData = new FormData();
    formData.append("action", AJAX_ACTION_EXPORT);
    formData.append("nonce", rumpLocalizedData.nonces.exportReport); // Ensure this nonce exists
    formData.append("stat_type", statType);

    fetch(rumpLocalizedData.ajax_url, {
      method: "POST",
      credentials: "same-origin",
      body: formData,
    })
      .then(async (response) => {
        if (!response.ok) {
          // Try to get error message from JSON response if possible
          let errorMsg = `HTTP error ${response.status}`;
          try {
            const errData = await response.json();
            errorMsg = errData.data?.message || errorMsg;
          } catch (e) {
            /* Ignore JSON parsing error */
          }
          throw new Error(errorMsg);
        }
        return response.blob();
      })
      .then((blob) => {
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.style.display = "none";
        a.href = url;
        a.download = `verification-report-${statType}-${
          new Date().toISOString().split("T")[0]
        }.csv`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
      })
      .catch((error) => {
        console.error("Export error:", error);
        alert(`Failed to generate verification report: ${error.message}`);
      })
      .finally(() => {
        // Restore button state
        if (exportButton) {
          exportButton.disabled = false;
          // Assuming 'exportReportButton' string is localized, provide default otherwise
          exportButton.textContent =
            rumpLocalizedData?.strings?.exportReportButton ||
            "Export Verification Report";
        }
      });
  }
});
