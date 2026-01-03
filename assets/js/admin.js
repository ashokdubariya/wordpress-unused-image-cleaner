jQuery(function($){
    'use strict';

    // Select all functionality for main table
    $('#aiuic-select-all, .aiuic-select-all-check').on('change', function() {
        var isChecked = $(this).prop('checked');
        $('.aiuic-file-checkbox:visible').prop('checked', isChecked);
        updateDeleteButton();
    });

    // Select all for restore table
    $('#aiuic-select-all-restore').on('change', function() {
        var isChecked = $(this).prop('checked');
        $('.aiuic-backup-checkbox').prop('checked', isChecked);
        updateBackupButtons();
    });

    // Individual checkbox change
    $('.aiuic-file-checkbox').on('change', function() {
        updateDeleteButton();
    });

    $('.aiuic-backup-checkbox').on('change', function() {
        updateBackupButtons();
    });

    // Update delete button state and count
    function updateDeleteButton() {
        var count = $('.aiuic-file-checkbox:checked').length;
        $('#aiuic-selected-count').text(count);
        $('#aiuic-delete-btn').prop('disabled', count === 0);
    }

    // Update restore button state and count
    function updateBackupButtons() {
        var count = $('.aiuic-backup-checkbox:checked').length;
        $('#aiuic-backup-count, #aiuic-backup-count-2').text(count);
        $('#aiuic-restore-btn, #aiuic-permanent-delete-btn').prop('disabled', count === 0);
    }

    // Confirm before delete
    $('#aiuic-delete-form').on('submit', function(e) {
        var count = $('.aiuic-file-checkbox:checked').length;
        if (count === 0) {
            e.preventDefault();
            alert('Please select at least one image to delete.');
            return false;
        }

        var message = 'You are about to move ' + count + ' image(s) to the backup folder.';

        if (!confirm(message)) {
            e.preventDefault();
            return false;
        }
    });

    // Confirm before restore
    $('#aiuic-restore-form').on('submit', function(e) {
        var count = $('.aiuic-backup-checkbox:checked').length;
        if (count === 0) {
            e.preventDefault();
            alert('Please select at least one file to restore.');
            return false;
        }

        var message = 'Restore ' + count + ' file(s) to their original locations?\n\n';
        message += 'Files will be moved back to where they were originally located.';

        if (!confirm(message)) {
            e.preventDefault();
            return false;
        }
    });

    // Handle permanent delete button click
    $('#aiuic-permanent-delete-btn').on('click', function(e) {
        e.preventDefault();
        
        var count = $('.aiuic-backup-checkbox:checked').length;
        if (count === 0) {
            alert('Please select at least one file to permanently delete.');
            return false;
        }

        var message = 'You are about to permanently delete ' + count + ' backup file(s) from the server.\n\n';
        message += 'Files will be deleted forever. No recovery possible.';

        if (!confirm(message)) {
            return false;
        }

        // Double confirmation for safety
        var finalConfirm = 'Final Warning - Last chance to Cancel\n\n';
        finalConfirm += 'Permanently delete ' + count + ' file(s) from the server?\n\n';
        finalConfirm += 'Click CANCEL to keep the files (recommended)\n';
        finalConfirm += 'Click OK to Delete Forever\n\n';
        finalConfirm += 'What would you like to do?';
        
        if (!confirm(finalConfirm)) {
            return false;
        }

        // Copy selected files to permanent delete form
        var $deleteForm = $('#aiuic-permanent-delete-form');
        var $container = $('#permanent-delete-files-container');
        $container.empty();
        
        $('.aiuic-backup-checkbox:checked').each(function() {
            var value = $(this).val();
            $container.append('<input type="hidden" name="permanent_delete_files[]" value="' + value + '" />');
        });
        
        // Submit the permanent delete form
        $deleteForm.submit();
    });

    // Settings form validation
    $('#aiuic-settings-form').on('submit', function(e) {
        var minScore = $('input[name="aiuic_settings[min_score]"]').val();
        
        if (minScore < 0 || minScore > 100) {
            e.preventDefault();
            alert('Invalid Value\n\nMinimum score must be between 0 and 100.\n\nPlease enter a valid number.');
            return false;
        }

        // Check if at least one file type is selected
        var fileTypesChecked = $('input[name="aiuic_settings[file_types][]"]:checked').length;
        if (fileTypesChecked === 0) {
            e.preventDefault();
            alert('No File Types Selected\n\nPlease select at least one file type to scan.\n\nRecommended: JPG, PNG, GIF, WebP');
            return false;
        }
    });

    // Auto-dismiss notices after 5 seconds
    setTimeout(function() {
        $('.notice.is-dismissible').fadeOut();
    }, 5000);

    // Initialize button states on page load
    if ($('.aiuic-file-checkbox').length > 0) {
        updateDeleteButton();
    }
    if ($('.aiuic-backup-checkbox').length > 0) {
        updateBackupButtons();
    }
});
