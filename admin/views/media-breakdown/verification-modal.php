<!-- Template for Verification Sample Card -->
<template id="rump-sample-card-template">
    <div class="rump-verification-sample">
        <div class="rump-sample-thumbnail">
            <img class="rump-sample-image" src="" alt="<?php esc_attr_e('Verification Sample Thumbnail', 'remove-unused-media-pro'); ?>">
            <div class="rump-no-thumbnail">
                <span><?php esc_html_e('No Preview', 'remove-unused-media-pro'); ?></span>
            </div>
        </div>
        <div class="rump-sample-details">
            <h4 class="rump-sample-title"></h4>
            <p class="rump-sample-id"></p>
            <div class="rump-usage-details">
                <p class="rump-usage-label"></p>
                <ul class="rump-usage-list"></ul>
            </div>
            <p class="rump-view-link-wrapper">
                <a href="#" target="_blank" class="button button-small rump-edit-link"><?php esc_html_e('View in Media Library', 'remove-unused-media-pro'); ?></a>
            </p>
        </div>
    </div>
</template>

<!-- Verification Modal -->
<div id="rump-verification-modal" class="rump-modal">
    <div class="rump-modal-content">
        <div class="rump-modal-header">
            <h2 class="rump-modal-title">Verification</h2>
            <span class="rump-modal-close">&times;</span>
        </div>
        <div class="rump-modal-content-inner">
            <!-- Sample verification data will be loaded here -->
        </div>
        <div class="rump-modal-footer">
            <button id="rump-verify-more" class="button button-secondary">Verify More Samples</button>
            <button id="rump-export-report" class="button button-primary">Export Verification Report</button>
        </div>
    </div>
</div>