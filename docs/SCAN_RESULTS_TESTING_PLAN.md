# Scan Results Page Testing Plan

## Pre-Testing Setup & Safety Measures

### 1. Create Full Site Backup

- [ ] **Files Backup**: Create complete backup of `/wp-content/uploads/` directory
- [ ] **Database Backup**: Export full WordPress database
- [ ] **Plugin State**: Document current plugin settings and any existing scan data
- [ ] **Test Restore**: Verify you can successfully restore from backups

### 2. Configure Plugin for Maximum Safety

```
Navigate to: Admin → Settings → Remove Unused Media Pro → Settings

Enable these safety settings:
- [x] Move to trash (instead of permanent delete)
- [x] Backup before delete (if available)
- [x] SQL backup (if available)
- [x] Enable logging (all levels)
```

### 3. Pre-Test System Check

- [ ] Verify trash functionality works (test with a non-important file)
- [ ] Check available disk space for backups
- [ ] Ensure you have admin access to both WordPress and server files
- [ ] Take note of current media library count

---

## Testing Sequence (Execute in Order)

### Phase 1: Scan Generation & Display Tests

#### Test 1.1: Initial Scan Creation

- [ ] Navigate to Dashboard → Run a **Quick Scan** first (safer, limited results)
- [ ] Monitor scan progress and verify completion
- [ ] Document scan statistics (total files, unused count, etc.)
- [ ] Navigate to Scan Results page
- [ ] **Verify**: Results display correctly with thumbnails, file info, dates

#### Test 1.2: Results Page UI Elements

- [ ] **Pagination**: Test different page sizes (10, 25, 50 items per page)
- [ ] **Sorting**: Test column sorting (name, size, date) if available
- [ ] **Search/Filter**: Test any search or filter functionality
- [ ] **Bulk Selection**: Test "Select All" and individual checkboxes
- [ ] **Verify**: All UI elements respond correctly

### Phase 2: Read-Only Feature Tests (Safest First)

#### Test 2.1: Verification Modal

- [ ] Click on any statistic (e.g., "X unused files") to open verification modal
- [ ] **Test Load More**: Click "Load More Samples" to verify pagination
- [ ] **Test Export**: Use "Export Report" button → verify CSV downloads correctly
- [ ] **Test Technical Details**: Toggle technical information display
- [ ] **Test Close**: Verify modal closes properly
- [ ] **Verify**: No data is modified, only displayed

#### Test 2.2: Individual File Inspection

- [ ] Click "View" link on several different file types (images, documents, etc.)
- [ ] Verify file details display correctly
- [ ] Check that WordPress edit links work
- [ ] **Verify**: No modifications made, only viewing

### Phase 3: Settings & Configuration Tests

#### Test 3.1: Operation Settings Toggle

- [ ] In Results page, toggle "Move to trash" vs "Permanently delete"
- [ ] Verify UI updates appropriately (warning messages, button text changes)
- [ ] Test the setting persists when page is refreshed
- [ ] **Verify**: Setting changes work but no files affected yet

#### Test 3.2: Batch Size Configuration

- [ ] Test different "Items per page" settings
- [ ] Verify pagination updates correctly
- [ ] Check that selection states persist across page changes
- [ ] **Verify**: Display changes only, no file operations

### Phase 4: Low-Risk Deletion Tests

#### Test 4.1: Single File to Trash (if enabled)

**Prerequisites**: Ensure "Move to trash" is enabled

- [ ] Select ONE file you've verified is truly unused
- [ ] Click "Move to Trash" for single item
- [ ] **Verify**: File appears in plugin's Trash section
- [ ] **Verify**: File is NOT in WordPress Media Library
- [ ] **Verify**: Physical file still exists on server in uploads folder
- [ ] Navigate to Trash page and verify file can be restored

#### Test 4.2: Trash Restoration Test

- [ ] From Trash page, restore the file from Test 4.1
- [ ] **Verify**: File reappears in WordPress Media Library
- [ ] **Verify**: File is removed from plugin's Trash
- [ ] **Verify**: File still physically exists and is accessible

#### Test 4.3: Bulk Selection (Small Batch)

- [ ] Select 3-5 files that are definitely unused
- [ ] Use bulk "Move to Trash" action
- [ ] Monitor the progress overlay/feedback
- [ ] **Verify**: All selected files moved to trash
- [ ] **Verify**: Files can be bulk restored from trash
- [ ] **Test Bulk Restore**: Restore all files from previous step

### Phase 5: Advanced Feature Tests

#### Test 5.1: Export Functionality

- [ ] Use "Export" feature to download results as CSV
- [ ] Open CSV and verify data accuracy
- [ ] Compare CSV data with what's displayed in UI
- [ ] **Verify**: Export contains expected columns and data

#### Test 5.2: Log Monitoring

- [ ] Navigate to Logs page
- [ ] Perform a small deletion operation
- [ ] **Verify**: Operations are logged correctly
- [ ] Check for any error or warning messages
- [ ] **Verify**: Log levels and filtering work

#### Test 5.3: Backup System Verification (if enabled)

- [ ] Check Backups page for any created backups
- [ ] Verify backup metadata (dates, file counts, etc.)
- [ ] **Test Small Restore**: If backups exist, test restoring 1-2 files
- [ ] **Verify**: Backup restoration works correctly

### Phase 6: Stress & Edge Case Tests

#### Test 6.1: Large Batch Operations

**Prerequisites**: Only proceed if all previous tests passed

- [ ] Select larger batch (10-20 files)
- [ ] Test bulk trash operation
- [ ] Monitor system performance and response times
- [ ] **Verify**: All operations complete successfully
- [ ] **Verify**: System remains responsive

#### Test 6.2: Error Handling

- [ ] Try to delete a file that's been manually removed from server
- [ ] Test with files that have permission issues
- [ ] **Verify**: Error messages are clear and helpful
- [ ] **Verify**: Partial failures are handled gracefully

#### Test 6.3: Concurrent Access

- [ ] Open multiple browser tabs to results page
- [ ] Perform operations in one tab, refresh others
- [ ] **Verify**: Data stays synchronized
- [ ] **Verify**: No conflicts or inconsistencies

---

## Post-Testing Verification

### Final System Check

- [ ] **Media Library Count**: Compare final count with pre-test count
- [ ] **File System Check**: Verify no unexpected files were permanently deleted
- [ ] **Database Integrity**: Check that database remains consistent
- [ ] **Plugin State**: Verify plugin settings remain as configured
- [ ] **Site Functionality**: Browse site to ensure no broken images/media

### Backup Verification

- [ ] **Test Full Restore**: If anything went wrong, verify you can fully restore
- [ ] **Document Results**: Note any bugs, unexpected behavior, or improvements needed
- [ ] **Clean Up**: Remove test trash items or restore site to pre-test state if desired

---

## Emergency Procedures

### If Something Goes Wrong

1. **Stop Immediately**: Don't perform more operations
2. **Check Logs**: Review plugin logs for error details
3. **Check Trash**: See if files can be restored from plugin trash
4. **Check Backups**: Verify backups are accessible and restorable
5. **Restore Process**: Use your file/database backups if needed

### Rollback Steps

1. Restore files from your pre-test backup
2. Restore database from your pre-test backup
3. Clear any plugin caches/transients
4. Verify site functionality returns to normal

---

## Notes Section

**Use this space to document findings during testing:**

- Scan Results: **\*\*\*\***\_\_\_\_**\*\*\*\***
- Issues Found: **\*\*\*\***\_\_\_\_**\*\*\*\***
- Performance Notes: **\*\***\_\_\_**\*\***
- Recommendations: **\*\***\_\_\_\_**\*\***

---

**Testing Date**: **\*\***\_\_\_\_**\*\***
**WordPress Version**: \***\*\_\_\_\_\*\***  
**Plugin Version**: **\*\***\_\_\_**\*\***
**Tester**: ****\*\*****\_\_****\*\*****
