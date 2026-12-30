jQuery(document).ready(function($) {

    // Inline row action: Optimize single image
    $(document).on('click', '.aweio-inline-optimize', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var imageId = $btn.data('id');

        if ($btn.hasClass('processing')) {
            return;
        }

        $btn.addClass('processing').text('Optimizing...');

        $.ajax({
            url: aweioAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aweio_process_image',
                nonce: aweioAdmin.nonce,
                id: imageId
            },
            success: function(response) {
                if (response && response.success && response.data) {
                    var label = response.data.status === 'skipped' ? 'Skipped' : 'Optimized!';
                    var color = response.data.status === 'skipped' ? '#b45309' : '#047857';
                    $btn.removeClass('processing').text(label).css({
                        'color': color,
                        'font-weight': '600',
                        'pointer-events': 'none'
                    });
                    if (response.data.message) {
                        $btn.attr('title', response.data.message);
                    }
                    if (response.data.status !== 'skipped') {
                        setTimeout(function() { location.reload(); }, 900);
                    }
                } else {
                    $btn.removeClass('processing').text('Failed').css('color', '#b91c1c');
                    var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Unknown error.';
                    alert('Error: ' + errMsg);
                }
            },
            error: function() {
                $btn.removeClass('processing').text('Error').css('color', '#b91c1c');
                alert('Server error or timeout.');
            }
        });
    });

    // Inline row action: Restore original image
    $(document).on('click', '.aweio-inline-restore', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var imageId = $btn.data('id');

        if ($btn.hasClass('processing')) {
            return;
        }

        if (!confirm('Restore the original image? This will delete the optimized WebP/AVIF version.')) {
            return;
        }

        $btn.addClass('processing').text('Restoring...');

        $.ajax({
            url: aweioAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aweio_restore_image',
                nonce: aweioAdmin.nonce,
                id: imageId
            },
            success: function(response) {
                if (response && response.success) {
                    $btn.removeClass('processing').text('Restored!').css({
                        'color': '#047857',
                        'font-weight': '600',
                        'pointer-events': 'none'
                    });
                    setTimeout(function() { location.reload(); }, 900);
                } else {
                    $btn.removeClass('processing').text('Failed').css('color', '#b91c1c');
                    var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Unknown error.';
                    alert('Error: ' + errMsg);
                }
            },
            error: function() {
                $btn.removeClass('processing').text('Error').css('color', '#b91c1c');
                alert('Server error or timeout.');
            }
        });
    });

    // Backup Disk Manager: Clear all verified backups
    $('#aweio-clear-backups-btn').on('click', function(e) {
        e.preventDefault();
        var $btn = $(this);

        if ($btn.prop('disabled')) {
            return;
        }

        if (!confirm('Delete all original backup files on disk? You will no longer be able to restore previously optimized images.')) {
            return;
        }

        $btn.prop('disabled', true).text('Clearing...');

        $.ajax({
            url: aweioAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aweio_clear_backups',
                nonce: aweioAdmin.nonce
            },
            success: function(response) {
                if (response && response.success && response.data) {
                    $('#aweio-backup-size').text('0 KB');
                    $('#aweio-backup-meta').text(response.data.message);
                    $btn.text('Backups Cleared');
                } else {
                    var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Failed to clear backups.';
                    alert('Error: ' + errMsg);
                    $btn.prop('disabled', false).text('Clear All Backups');
                }
            },
            error: function() {
                alert('Server error while clearing backups.');
                $btn.prop('disabled', false).text('Clear All Backups');
            }
        });
    });

    // Bulk processing state machine (Pause / Resume / Retry Failed)
    var queueIds = [];
    var failedIds = [];
    var totalImages = 0;
    var currentIndex = 0;
    var successCount = 0;
    var skippedCount = 0;
    var errorCount = 0;
    var isPaused = false;
    var isRunning = false;

    var $progressBar = $('#aweio-progress-fill-active').length ? $('#aweio-progress-fill-active') : $('#aweio-progress-fill');
    var $progressText = $('#aweio-progress-text');
    var $statusText = $('#aweio-status-text');
    var $logList = $('#aweio-log-list');
    var $returnBtn = $('#aweio-return-btn');
    var $pauseBtn = $('#aweio-pause-btn');
    var $retryBtn = $('#aweio-retry-btn');
    var $unoptimizedCount = $('#aweio-unoptimized-count');

    function updateProgress() {
        var percentage = totalImages > 0 ? Math.round((currentIndex / totalImages) * 100) : 0;
        $progressBar.css('width', percentage + '%');
        $progressText.text(percentage + '%');
    }

    function logMessage(message, kind) {
        var $li = $('<li>').text(message);
        if (kind === 'error') {
            $li.addClass('error');
        } else if (kind === 'skipped') {
            $li.addClass('skipped');
        } else {
            $li.addClass('success');
        }
        $logList.prepend($li);
    }

    function finishRun() {
        isRunning = false;
        isPaused = false;
        $pauseBtn.hide();
        $statusText.text('Optimization complete! Auto-healing website caches...').css('color', '#2563eb');
        $progressBar.css('background-color', '#059669');

        $.ajax({
            url: aweioAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aweio_auto_heal_caches',
                nonce: aweioAdmin.nonce
            },
            complete: function() {
                var completeMsg = 'Complete! Optimized: ' + successCount + ', Skipped: ' + skippedCount + ', Errors: ' + errorCount;
                $statusText.text(completeMsg).css('color', '#0f172a');
                $returnBtn.show();

                if (failedIds.length > 0) {
                    $retryBtn.text('Retry Failed (' + failedIds.length + ')').show();
                } else {
                    $retryBtn.hide();
                    if (typeof aweioAdmin.isDashboard !== 'undefined' && aweioAdmin.isDashboard) {
                        setTimeout(function() { location.reload(); }, 1800);
                    }
                }
            }
        });
    }

    function processNextImage() {
        if (isPaused) {
            isRunning = false;
            $statusText.text('Paused at ' + currentIndex + ' of ' + totalImages + '. Click Resume to continue.').css('color', '#b45309');
            return;
        }

        if (currentIndex >= totalImages) {
            finishRun();
            return;
        }

        isRunning = true;
        var imageId = queueIds[currentIndex];
        $statusText.text('Processing image ' + (currentIndex + 1) + ' of ' + totalImages + '...').css('color', '#334155');

        $.ajax({
            url: aweioAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aweio_process_image',
                nonce: aweioAdmin.nonce,
                id: imageId
            },
            success: function(response) {
                if (response && response.success && response.data) {
                    var msg = response.data.message || '';
                    if (response.data.status === 'skipped' || msg.indexOf('Skipped:') !== -1) {
                        skippedCount++;
                        logMessage('ID ' + imageId + ': ' + msg, 'skipped');
                    } else {
                        successCount++;
                        logMessage('ID ' + imageId + ': ' + msg, 'success');

                        if ($unoptimizedCount.length) {
                            var currentCount = parseInt($unoptimizedCount.text(), 10);
                            if (currentCount > 0) {
                                $unoptimizedCount.text(currentCount - 1);
                            }
                        }
                    }
                } else {
                    errorCount++;
                    failedIds.push(imageId);
                    var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Unknown error.';
                    logMessage('ID ' + imageId + ' Error: ' + errMsg, 'error');
                }
            },
            error: function() {
                errorCount++;
                failedIds.push(imageId);
                logMessage('ID ' + imageId + ' Failed: Server error or timeout.', 'error');
            },
            complete: function() {
                currentIndex++;
                updateProgress();
                processNextImage();
            }
        });
    }

    function startQueue(ids) {
        queueIds = ids.slice();
        failedIds = [];
        totalImages = queueIds.length;
        currentIndex = 0;
        successCount = 0;
        skippedCount = 0;
        errorCount = 0;
        isPaused = false;

        $retryBtn.hide();
        $returnBtn.hide();
        $pauseBtn.text('Pause').show();
        $progressBar.css({ 'width': '0%', 'background-color': '#2563eb' });
        $progressText.text('0%');

        if (totalImages > 0) {
            processNextImage();
        }
    }

    // Pause / Resume toggle
    $pauseBtn.on('click', function(e) {
        e.preventDefault();
        if (!isPaused) {
            isPaused = true;
            $pauseBtn.text('Resume');
            if (isRunning) {
                $statusText.text('Pausing after current image finishes...').css('color', '#b45309');
            }
        } else {
            isPaused = false;
            $pauseBtn.text('Pause');
            if (!isRunning) {
                processNextImage();
            }
        }
    });

    // Retry only failed attachments
    $retryBtn.on('click', function(e) {
        e.preventDefault();
        if (failedIds.length === 0) {
            return;
        }
        startQueue(failedIds.slice());
    });

    // Auto-start Media Library bulk page using data-ids attribute (zero inline script tag)
    var $bulkApp = $('#aweio-bulk-app');
    if ($bulkApp.length) {
        var rawIds = $bulkApp.attr('data-ids');
        if (rawIds) {
            try {
                var parsedIds = JSON.parse(rawIds);
                if (Array.isArray(parsedIds) && parsedIds.length > 0) {
                    startQueue(parsedIds);
                }
            } catch (err) {
                $statusText.text('Invalid batch queue data.').css('color', '#b91c1c');
            }
        }
    }

    // Dashboard Start Button Logic
    $('#aweio-start-bulk-btn').on('click', function(e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.text('Preparing...').prop('disabled', true);

        $.ajax({
            url: aweioAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aweio_get_unoptimized_ids',
                nonce: aweioAdmin.nonce
            },
            success: function(response) {
                if (response && response.success && response.data && Array.isArray(response.data.ids) && response.data.ids.length > 0) {
                    $btn.hide();
                    $('#aweio-dashboard-processing').slideDown();
                    startQueue(response.data.ids);
                } else {
                    $btn.text('No remaining images found.').prop('disabled', true);
                }
            },
            error: function() {
                alert('Failed to fetch images. Please try again.');
                $btn.text('Optimize All Remaining Images').prop('disabled', false);
            }
        });
    });
});
