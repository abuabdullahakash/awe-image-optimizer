jQuery(document).ready(function($) {

    // Inline row action click handler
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
                if (response.success) {
                    $btn.removeClass('processing').text('Optimized!').css({
                        'color': 'green',
                        'font-weight': 'bold',
                        'pointer-events': 'none'
                    });
                } else {
                    $btn.removeClass('processing').text('Failed').css('color', 'red');
                    var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Unknown error.';
                    alert('Error: ' + errMsg);
                }
            },
            error: function() {
                $btn.removeClass('processing').text('Error').css('color', 'red');
                alert('Server error or timeout.');
            }
        });
    });

    // Inline row action restore handler
    $(document).on('click', '.aweio-inline-restore', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var imageId = $btn.data('id');
        
        if ($btn.hasClass('processing')) {
            return;
        }

        if (!confirm('Are you sure you want to restore the original image? This will delete the WebP version.')) {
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
                if (response.success) {
                    $btn.removeClass('processing').text('Restored!').css({
                        'color': 'green',
                        'font-weight': 'bold',
                        'pointer-events': 'none'
                    });
                    setTimeout(function() { location.reload(); }, 1000);
                } else {
                    $btn.removeClass('processing').text('Failed').css('color', 'red');
                    var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Unknown error.';
                    alert('Error: ' + errMsg);
                }
            },
            error: function() {
                $btn.removeClass('processing').text('Error').css('color', 'red');
                alert('Server error or timeout.');
            }
        });
    });

    // Bulk processing logic
    var totalImages = 0;
    var currentIndex = 0;
    var successCount = 0;
    var skippedCount = 0;
    var errorCount = 0;

    var $progressBar = $('#aweio-progress-fill');
    var $progressText = $('#aweio-progress-text');
    var $statusText = $('#aweio-status-text');
    var $logList = $('#aweio-log-list');
    var $returnBtn = $('#aweio-return-btn');
    var $unoptimizedCount = $('#aweio-unoptimized-count'); // For dashboard

    // Use active dashboard progress bar if it exists
    if ($('#aweio-progress-fill-active').length) {
        $progressBar = $('#aweio-progress-fill-active');
    }

    function updateProgress() {
        var percentage = Math.round((currentIndex / totalImages) * 100);
        $progressBar.css('width', percentage + '%');
        $progressText.text(percentage + '%');
    }

    function logMessage(message, isError, isSkipped) {
        var $li = $('<li>').text(message);
        if (isError) {
            $li.addClass('error');
        } else if (isSkipped) {
            $li.css('color', '#8a2424');
        } else {
            $li.addClass('success');
        }
        $logList.prepend($li);
    }

    function processNextImage() {
        if (currentIndex >= totalImages) {
            $statusText.text('Optimization complete! Auto-healing website caches...').css('color', '#2271b1');
            $progressBar.css('background-color', '#46b450');
            
            // Trigger Auto-Heal
            $.ajax({
                url: aweioAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aweio_auto_heal_caches',
                    nonce: aweioAdmin.nonce
                },
                complete: function() {
                    var completeMsg = 'Optimization complete! Successfully optimized: ' + successCount + ', Skipped: ' + skippedCount + ', Errors: ' + errorCount;
                    $statusText.text(completeMsg).css('color', '#3c434a');
                    $returnBtn.show();
                    
                    // If on dashboard, reload after 2 seconds to update stats properly
                    if (typeof aweioAdmin.isDashboard !== 'undefined' && aweioAdmin.isDashboard) {
                        setTimeout(function() {
                            location.reload();
                        }, 2000);
                    }
                }
            });
            return;
        }

        var imageId = aweioImageIds[currentIndex];
        $statusText.text('Processing image ' + (currentIndex + 1) + ' of ' + totalImages + '...');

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
                        logMessage('Image ID ' + imageId + ': ' + msg, false, true);
                    } else {
                        successCount++;
                        logMessage('Image ID ' + imageId + ': ' + msg, false, false);
                        
                        // Update live count on dashboard
                        if ($unoptimizedCount.length) {
                            var currentCount = parseInt($unoptimizedCount.text(), 10);
                            if (currentCount > 0) $unoptimizedCount.text(currentCount - 1);
                        }
                    }
                } else {
                    errorCount++;
                    var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Unknown error.';
                    logMessage('Image ID ' + imageId + ' Error: ' + errMsg, true, false);
                }
            },
            error: function() {
                errorCount++;
                logMessage('Image ID ' + imageId + ' Failed: Server error or timeout.', true, false);
            },
            complete: function() {
                currentIndex++;
                updateProgress();
                processNextImage();
            }
        });
    }

    // Auto-start for Media Library bulk action
    if (typeof aweioImageIds !== 'undefined' && aweioImageIds.length > 0) {
        totalImages = aweioImageIds.length;
        processNextImage();
    }

    // Dashboard Start Button Logic
    $('#aweio-start-bulk-btn').on('click', function(e) {
        e.preventDefault();
        var $btn = $(this);
        
        $btn.text('Preparing...').prop('disabled', true);
        
        // Fetch unoptimized IDs
        $.ajax({
            url: aweioAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aweio_get_unoptimized_ids',
                nonce: aweioAdmin.nonce
            },
            success: function(response) {
                if (response.success && response.data.ids.length > 0) {
                    window.aweioImageIds = response.data.ids;
                    totalImages = aweioImageIds.length;
                    
                    $btn.hide();
                    $('#aweio-dashboard-processing').slideDown();
                    
                    processNextImage();
                } else {
                    $btn.text('No images found or server error.').css('background', '#d63638');
                }
            },
            error: function() {
                alert('Failed to fetch images. Please try again.');
                $btn.text('Optimize All Remaining Images').prop('disabled', false);
            }
        });
    });
});
