# Orphan Image Cleaner 504 Timeout Fix

## Problem

The orphan image cleaner was experiencing 504 Gateway Timeout errors during chunked scanning, even though it was designed to prevent these timeouts. The issue occurred because the original chunking strategy processed entire directories as atomic units, but some directories contained thousands of files that took longer than 30 seconds to process.

## Root Cause

- **Original chunking**: Directory-level chunking (process entire directory before moving to next)
- **Issue**: Large directories with 1000+ files could take >30 seconds to process completely
- **Result**: 504 timeouts on directories with many files

## Solution: File-Level Chunking

Modified the scanner to implement file-level chunking within directories:

### Key Changes

1. **Added file position tracking**:

   - `current_file_index_in_directory`: Tracks position within current directory
   - `current_directory_files`: Caches files in current directory
   - `max_files_per_chunk`: Limits files processed per chunk (1000 files)

2. **Modified `process_chunk()` method**:

   - Processes maximum of 1000 files per chunk regardless of directory boundaries
   - Maintains state across chunks for partial directory processing
   - Resumes from last file position in subsequent chunks

3. **New helper methods**:

   - `get_directory_files()`: Gets all image files in a directory
   - `scan_directory_files_chunk()`: Processes subset of files within a directory

4. **Enhanced logging**:
   - Debug logs show file-level chunk processing
   - Progress tracking shows files processed per chunk

## How It Works

### Before (Directory-Level Chunking)

```
Chunk 1: Process Directory A (2000 files) → 35+ seconds → 504 timeout
```

### After (File-Level Chunking)

```
Chunk 1: Process Directory A files 0-999    → ~15 seconds ✓
Chunk 2: Process Directory A files 1000-1999 → ~15 seconds ✓
Chunk 3: Process Directory B files 0-999    → ~15 seconds ✓
```

## Verification

### 1. Check Logs

Look for these log entries in the RUMP logs:

```
[Orphan Scanner] Processing file chunk - directory: 2024-01, total_files_in_dir: 2500, start_index: 0, files_to_process: 1000
[Orphan Scanner] File chunk completed - files_processed: 1000, orphans_found: 245
```

### 2. Monitor AJAX Responses

- `chunk_files_processed` should never exceed 1000
- Multiple chunks should process the same directory with different file positions
- Progress should show granular file counts

### 3. Expected Behavior

- No more 504 timeouts on large directories
- Consistent chunk processing times (~15-25 seconds)
- Progress updates show files processed per chunk
- Scan can handle directories with 10,000+ files

## Configuration

### Timeout Settings

- `max_execution_time`: 25 seconds (stays under 30s server limit)
- `max_files_per_chunk`: 1000 files (adjustable if needed)

### Performance Tuning

If timeouts still occur:

1. Reduce `max_files_per_chunk` to 500
2. Reduce `max_execution_time` to 20 seconds
3. Check server configuration for shorter timeout limits

## Testing Scenarios

### Test 1: Large Directory

- Directory with 5000+ files
- Should process in 5+ chunks
- Each chunk should complete in <25 seconds

### Test 2: Many Small Directories

- 100 directories with 50 files each
- Should process multiple directories per chunk
- Total files per chunk should not exceed 1000

### Test 3: Mixed Sizes

- Mix of large (2000+ files) and small (10-50 files) directories
- Should handle transition between directory sizes smoothly
- File position tracking should work correctly

## Implementation Details

### State Management

The scan state now includes:

```php
'current_directory_index' => 0,           // Current directory being processed
'current_file_index_in_directory' => 0,  // Current file position in directory
'current_directory_files' => [],         // Cached file list for current directory
```

### Chunk Processing Logic

1. Check if directory files are cached, if not load them
2. Process up to `max_files_per_chunk` files starting from current position
3. Update file position in directory
4. If directory complete, move to next directory and reset position
5. Continue until timeout or completion

This ensures true protection against timeouts regardless of directory size while maintaining efficient progress tracking.
