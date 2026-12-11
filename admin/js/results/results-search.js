/**
 * AJAX search for the RUMP Scan Results page.
 * Searches across all unused items, not only the current page.
 */
(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", () => {
    const resultsWrap = document.querySelector(".wrap.rump-results");
    const searchInput = document.getElementById("rump-results-search");
    const searchStatus = document.getElementById("rump-search-status");
    const tableBody = document.getElementById("rump-results-tbody");

    if (!resultsWrap || !searchInput || !tableBody) {
      return;
    }

    if (typeof rumpLocalizedData === "undefined") {
      console.error("rumpLocalizedData missing; results search disabled.");
      return;
    }

    const paginationBlocks = Array.from(
      document.querySelectorAll(".rump-tablenav-pages")
    );

    const initialState = {
      tbodyHtml: tableBody.innerHTML,
      pagination: paginationBlocks.map((block) => ({
        innerHTML: block.innerHTML,
        className: block.className,
      })),
    };

    const state = {
      search: "",
      currentPage: 1,
      perPage: parseInt(resultsWrap.dataset.perPage, 10) || 100,
      totalUnfiltered: parseInt(resultsWrap.dataset.totalItems, 10) || 0,
      isSearchActive: false,
      debounceTimer: null,
      requestId: 0,
    };

    /**
     * @param {string} action
     * @param {object} data
     * @returns {Promise<object>}
     */
    async function rumpFetch(action, data = {}) {
      const body = new URLSearchParams();
      body.append("action", action);

      const nonce = rumpLocalizedData.nonces?.searchResults;
      if (!nonce) {
        throw new Error("Search nonce missing.");
      }
      body.append("nonce", nonce);

      for (const key in data) {
        if (Object.hasOwnProperty.call(data, key)) {
          body.append(key, data[key]);
        }
      }

      const response = await fetch(rumpLocalizedData.ajax_url, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body,
        credentials: "same-origin",
      });

      if (!response.ok) {
        throw new Error(`HTTP error ${response.status}`);
      }

      const result = await response.json();
      if (!result.success) {
        const message =
          result.data?.message ||
          rumpLocalizedData.strings?.searchError ||
          "Search failed.";
        throw new Error(message);
      }

      return result.data || {};
    }

    /**
     * @param {object} item
     * @returns {string}
     */
    function buildRowHtml(item) {
      const thumbnailHtml = item.thumbnail
        ? `<img src="${escapeAttr(item.thumbnail)}" alt="${escapeAttr(item.title)}" class="rump-thumbnail">`
        : '<div class="rump-no-thumbnail"></div>';

      return `<tr>
        <td class="check-column">
          <input type="checkbox" name="attachment_ids[]" value="${escapeAttr(String(item.id))}" class="rump-attachment-cb">
        </td>
        <td class="column-thumbnail">${thumbnailHtml}</td>
        <td class="column-title">
          <strong>
            <a href="${escapeAttr(item.edit_url)}" target="_blank">${escapeHtml(item.title)}</a>
          </strong>
          <br>
          <span class="rump-attachment-id">ID: ${escapeHtml(String(item.id))}</span>
        </td>
        <td class="column-filename">${escapeHtml(item.filename)}</td>
        <td class="column-dimensions">${escapeHtml(item.dimensions)}</td>
        <td class="column-size">${escapeHtml(item.size_formatted)}</td>
        <td class="column-date">${escapeHtml(item.date_formatted)}</td>
        <td class="column-actions">
          <button type="button" class="button rump-delete-single" data-id="${escapeAttr(String(item.id))}">
            ${escapeHtml(item.delete_label)}
          </button>
          <a href="${escapeAttr(item.url)}" target="_blank" class="button rump-view-single">
            ${escapeHtml(item.view_label)}
          </a>
        </td>
      </tr>`;
    }

    /**
     * @param {string} value
     * @returns {string}
     */
    function escapeHtml(value) {
      const div = document.createElement("div");
      div.textContent = value;
      return div.innerHTML;
    }

    /**
     * @param {string} value
     * @returns {string}
     */
    function escapeAttr(value) {
      return escapeHtml(value).replace(/"/g, "&quot;");
    }

    /**
     * @param {object} data
     */
    function renderTable(data) {
      if (!data.items || data.items.length === 0) {
        const emptyMessage =
          rumpLocalizedData.strings?.searchNoResults ||
          "No matching unused media found.";
        tableBody.innerHTML = `<tr class="rump-no-results-row"><td colspan="8">${escapeHtml(emptyMessage)}</td></tr>`;
        return;
      }

      tableBody.innerHTML = data.items.map(buildRowHtml).join("");
      document.dispatchEvent(new CustomEvent("rump:results-table-updated"));
    }

    /**
     * @param {number} currentPage
     * @param {number} totalPages
     * @returns {string}
     */
    function buildPaginationHtml(currentPage, totalPages) {
      if (totalPages <= 1) {
        return "";
      }

      const parts = [];

      if (currentPage > 1) {
        parts.push(
          `<a href="#" class="rump-search-page page-numbers" data-page="${currentPage - 1}">&laquo;</a>`
        );
      }

      const windowSize = 5;
      let start = Math.max(1, currentPage - Math.floor(windowSize / 2));
      let end = Math.min(totalPages, start + windowSize - 1);
      start = Math.max(1, end - windowSize + 1);

      for (let page = start; page <= end; page++) {
        if (page === currentPage) {
          parts.push(
            `<span class="page-numbers current" aria-current="page">${page}</span>`
          );
        } else {
          parts.push(
            `<a href="#" class="rump-search-page page-numbers" data-page="${page}">${page}</a>`
          );
        }
      }

      if (currentPage < totalPages) {
        parts.push(
          `<a href="#" class="rump-search-page page-numbers" data-page="${currentPage + 1}">&raquo;</a>`
        );
      }

      return parts.join("");
    }

    /**
     * @param {object} data
     */
    function updatePagination(data) {
      const countLabel = formatCountLabel(data);

      paginationBlocks.forEach((block) => {
        const countEl = block.querySelector(".rump-displaying-num");
        const linksEl = block.querySelector(".rump-pagination-links");

        if (countEl) {
          countEl.textContent = countLabel;
        }

        if (linksEl) {
          linksEl.innerHTML = buildPaginationHtml(
            data.current_page,
            data.total_pages
          );
        }

        if (data.total_pages > 1) {
          block.classList.remove("one-page");
        } else {
          block.classList.add("one-page");
        }
      });
    }

    /**
     * @param {object} data
     * @returns {string}
     */
    function formatCountLabel(data) {
      if (data.is_searching) {
        const template =
          data.total === 1
            ? rumpLocalizedData.strings?.searchResultSingular || "%d result"
            : rumpLocalizedData.strings?.searchResultPlural || "%d results";
        return template.replace("%d", String(data.total));
      }

      const template = rumpLocalizedData.strings?.itemsCount || "%d items";
      return template.replace("%d", String(data.total));
    }

    /**
     * @param {string} message
     */
    function setSearchStatus(message) {
      if (searchStatus) {
        searchStatus.textContent = message;
      }
    }

    function restoreInitialResults() {
      tableBody.innerHTML = initialState.tbodyHtml;

      paginationBlocks.forEach((block, index) => {
        const saved = initialState.pagination[index];
        if (!saved) {
          return;
        }
        block.innerHTML = saved.innerHTML;
        block.className = saved.className;
      });

      state.isSearchActive = false;
      state.search = "";
      state.currentPage = 1;
      setSearchStatus("");
      resultsWrap.classList.remove("rump-results-searching");
      document.dispatchEvent(new CustomEvent("rump:results-table-updated"));
    }

    /**
     * @param {number} [page]
     */
    async function runSearch(page) {
      const searchTerm = searchInput.value.trim();
      state.search = searchTerm;
      state.currentPage = page || 1;
      state.isSearchActive = searchTerm !== "";

      if (!state.isSearchActive) {
        restoreInitialResults();
        return;
      }

      const requestId = ++state.requestId;
      setSearchStatus(rumpLocalizedData.strings?.searching || "Searching…");
      resultsWrap.classList.add("rump-results-searching");

      try {
        const data = await rumpFetch("rump_search_unused_media", {
          search: searchTerm,
          paged: state.currentPage,
          per_page: state.perPage,
        });

        if (requestId !== state.requestId) {
          return;
        }

        renderTable(data);
        updatePagination(data);

        if (data.total === 0) {
          setSearchStatus(
            rumpLocalizedData.strings?.searchNoResults || "No matches."
          );
        } else {
          const statusTemplate =
            rumpLocalizedData.strings?.searchStatusFound ||
            "Found %1$d of %2$d unused files matching your search.";
          setSearchStatus(
            statusTemplate
              .replace("%1$d", String(data.total))
              .replace("%2$d", String(data.total_unfiltered))
          );
        }
      } catch (error) {
        if (requestId !== state.requestId) {
          return;
        }
        setSearchStatus(error.message);
      } finally {
        if (requestId === state.requestId) {
          resultsWrap.classList.remove("rump-results-searching");
        }
      }
    }

    searchInput.addEventListener("input", () => {
      clearTimeout(state.debounceTimer);

      if (searchInput.value.trim() === "") {
        if (state.isSearchActive) {
          restoreInitialResults();
        }
        return;
      }

      state.debounceTimer = setTimeout(() => {
        runSearch(1);
      }, 350);
    });

    searchInput.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && searchInput.value !== "") {
        searchInput.value = "";
        restoreInitialResults();
      }
    });

    document.addEventListener("click", (event) => {
      const target = event.target;
      if (!(target instanceof Element)) {
        return;
      }

      const pageLink = target.closest(".rump-search-page");
      if (!pageLink || !state.isSearchActive) {
        return;
      }

      event.preventDefault();
      const page = parseInt(pageLink.getAttribute("data-page"), 10);
      if (!Number.isNaN(page) && page > 0) {
        runSearch(page);
      }
    });

    const perPageSelect = document.getElementById("per-page-select");
    if (perPageSelect) {
      perPageSelect.addEventListener("change", () => {
        if (state.isSearchActive) {
          state.perPage = parseInt(perPageSelect.value, 10) || state.perPage;
          runSearch(1);
          return;
        }
        perPageSelect.closest("form")?.submit();
      });
    }
  });
})();
