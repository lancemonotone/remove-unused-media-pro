/**
 * Remove Unused Media Pro - Main Admin JavaScript Entry Point
 *
 * This file is enqueued on all RUMP admin pages.
 * It should ideally act as an entry point for a build process.
 *
 * For now, individual feature scripts (
 *  - dashboard/scan-controls.js,
 *  - media-breakdown/stats-display.js,
 *  - results/results-actions.js,
 *  - logs/logs-actions.js
 * ) need to check for specific elements on the page
 * before executing their logic, as they are currently loaded globally
 * via manual inclusion or will be bundled here.
 */

document.addEventListener("DOMContentLoaded", () => {
  console.log(
    "RUMP Admin JS Loaded. Screen:",
    rumpLocalizedData?.current_screen_id
  );

  // --- Initialize Core Functionality (if any) ---
  // e.g., common UI elements, global handlers

  // --- Conditional Loading/Execution of Feature Modules ---
  // In a real build setup, you would import modules:
  // import initScanControls from './dashboard/scan-controls.js';
  // import initStatsDisplay from './media-breakdown/stats-display.js';
  // ... etc.

  // Then call their initializers conditionally:
  // if (document.getElementById('rump-scan-card')) {
  //     initScanControls(rumpLocalizedData);
  // }
  // if (document.getElementById('rump-usage-chart')) {
  //     initStatsDisplay(rumpLocalizedData);
  // }
  // ... etc.

  // --- TEMPORARY WORKAROUND (until build process) ---
  // Since the individual files are separate for now and we can't easily
  // include them here without a build step, we rely on the fact that
  // they will be loaded IF they are included (which they are not currently
  // by the Assets class). For the moment, the logic inside each of those files
  // needs to self-contain the check for its relevant page elements.

  // If we were manually including them for testing (NOT RECOMMENDED FOR PROD):
  // Assuming scan-controls.js, stats-display.js etc., are loaded via <script> tags
  // or concatenated manually, their internal checks would handle execution.

  console.log("RUMP Localized Data:", rumpLocalizedData);
});
