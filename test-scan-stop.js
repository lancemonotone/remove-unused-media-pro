/**
 * Test Script for RUMP Scan Stop Functionality
 *
 * Open browser console on RUMP admin page and paste these functions to test.
 * Make sure you're on a RUMP admin page where rumpLocalizedData is available.
 */

// Test function to check cron jobs
async function testCheckCronJobs() {
  if (typeof rumpLocalizedData === "undefined") {
    console.error(
      "rumpLocalizedData not available. Make sure you are on a RUMP admin page."
    );
    return;
  }

  const formData = new FormData();
  formData.append("action", "rump_debug_test_scan_stop");
  formData.append("debug_action", "check_cron_jobs");
  formData.append("nonce", rumpLocalizedData.nonce);

  try {
    const response = await fetch(rumpLocalizedData.ajax_url, {
      method: "POST",
      body: formData,
    });
    const data = await response.json();
    console.log("Cron Jobs Check:", data);
    return data;
  } catch (error) {
    console.error("Error checking cron jobs:", error);
  }
}

// Test function to check scan state
async function testCheckScanState() {
  if (typeof rumpLocalizedData === "undefined") {
    console.error(
      "rumpLocalizedData not available. Make sure you are on a RUMP admin page."
    );
    return;
  }

  const formData = new FormData();
  formData.append("action", "rump_debug_test_scan_stop");
  formData.append("debug_action", "check_scan_state");
  formData.append("nonce", rumpLocalizedData.nonce);

  try {
    const response = await fetch(rumpLocalizedData.ajax_url, {
      method: "POST",
      body: formData,
    });
    const data = await response.json();
    console.log("Scan State Check:", data);
    return data;
  } catch (error) {
    console.error("Error checking scan state:", error);
  }
}

// Test function to force clear cron jobs
async function testForceClearCron() {
  if (typeof rumpLocalizedData === "undefined") {
    console.error(
      "rumpLocalizedData not available. Make sure you are on a RUMP admin page."
    );
    return;
  }

  const formData = new FormData();
  formData.append("action", "rump_debug_test_scan_stop");
  formData.append("debug_action", "force_clear_cron");
  formData.append("nonce", rumpLocalizedData.nonce);

  try {
    const response = await fetch(rumpLocalizedData.ajax_url, {
      method: "POST",
      body: formData,
    });
    const data = await response.json();
    console.log("Force Clear Cron:", data);
    return data;
  } catch (error) {
    console.error("Error clearing cron jobs:", error);
  }
}

// Test function to set stop transient
async function testSetStopTransient() {
  if (typeof rumpLocalizedData === "undefined") {
    console.error(
      "rumpLocalizedData not available. Make sure you are on a RUMP admin page."
    );
    return;
  }

  const formData = new FormData();
  formData.append("action", "rump_debug_test_scan_stop");
  formData.append("debug_action", "test_stop_transient");
  formData.append("nonce", rumpLocalizedData.nonce);

  try {
    const response = await fetch(rumpLocalizedData.ajax_url, {
      method: "POST",
      body: formData,
    });
    const data = await response.json();
    console.log("Set Stop Transient:", data);
    return data;
  } catch (error) {
    console.error("Error setting stop transient:", error);
  }
}

// Test function to clear stop transient
async function testClearStopTransient() {
  if (typeof rumpLocalizedData === "undefined") {
    console.error(
      "rumpLocalizedData not available. Make sure you are on a RUMP admin page."
    );
    return;
  }

  const formData = new FormData();
  formData.append("action", "rump_debug_test_scan_stop");
  formData.append("debug_action", "clear_stop_transient");
  formData.append("nonce", rumpLocalizedData.nonce);

  try {
    const response = await fetch(rumpLocalizedData.ajax_url, {
      method: "POST",
      body: formData,
    });
    const data = await response.json();
    console.log("Clear Stop Transient:", data);
    return data;
  } catch (error) {
    console.error("Error clearing stop transient:", error);
  }
}

// Comprehensive test function
async function runComprehensiveScanStopTest() {
  console.log("=== RUMP Scan Stop Test Started ===");

  console.log("\n1. Checking initial cron jobs...");
  await testCheckCronJobs();

  console.log("\n2. Checking initial scan state...");
  await testCheckScanState();

  console.log("\n3. Setting stop transient...");
  await testSetStopTransient();

  console.log("\n4. Checking scan state after stop transient...");
  await testCheckScanState();

  console.log("\n5. Force clearing cron jobs...");
  await testForceClearCron();

  console.log("\n6. Checking cron jobs after clear...");
  await testCheckCronJobs();

  console.log("\n7. Clearing stop transient...");
  await testClearStopTransient();

  console.log("\n=== RUMP Scan Stop Test Completed ===");
}

// Usage instructions
console.log(`
RUMP Scan Stop Test Functions Available:
- testCheckCronJobs()       - Check scheduled RUMP cron jobs
- testCheckScanState()      - Check current scan state
- testForceClearCron()      - Force clear all verifier cron jobs
- testSetStopTransient()    - Set the stop request transient
- testClearStopTransient()  - Clear the stop request transient
- runComprehensiveScanStopTest() - Run all tests in sequence

To test scan stop functionality:
1. Start a scan normally through the UI
2. Run: await testCheckCronJobs() to see scheduled jobs
3. Click "Stop Scan" button or run: await testSetStopTransient()
4. Run: await testCheckCronJobs() again to see if jobs are cleared
5. Check debug.log for stop request detection messages
`);
