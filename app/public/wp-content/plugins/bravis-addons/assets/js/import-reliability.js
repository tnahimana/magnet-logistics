(function ($) {
    'use strict';

    var demoId = '';
    var running = false;
    var runId = '';
    var uploading = false;

    $.ajaxPrefilter(function (options, originalOptions, xhr) {
        var data = originalOptions.data;
        if (data && data.action === 'pxlart_prepare_demo_package') {
            demoId = String(data.demo || '');
            prepareManualDownload();
            // Keep the legacy theme callback's JSON string contract, but reject
            // invalid payloads before its unguarded JSON.parse can strand the UI.
            options.dataTypes = ['pxldemo'];
            options.converters = $.extend({}, options.converters, {
                'text pxldemo': function (text) {
                    var result = JSON.parse(text);
                    if (!result || (result.stat !== 0 && result.stat !== 1)) {
                        throw new Error('Invalid demo package response');
                    }
                    return text;
                }
            });
            options.timeout = options.timeout || 180000;
            xhr.always(function () {
                $('.pxl-demo-loader').removeClass('active is-active');
            });
            xhr.fail(function (response) {
                var message = response.status === 403 || response.responseText === '-1'
                    ? pxlImportReliability.sessionExpired : pxlImportReliability.downloadFailed;
                $('.pxl-demo-error-confirm').find('.message').text(message);
                $('.pxl-demo-error-confirm').addClass('is-active');
            });
        }
        if (window.FormData && data instanceof window.FormData) {
            if (String(data.get('action') || '').indexOf('pxlart_') === 0 && !data.has('pxl_import_nonce')) {
                data.append('pxl_import_nonce', pxlImportReliability.nonce);
            }
        } else if (data && typeof data === 'object' && String(data.action || '').indexOf('pxlart_') === 0) {
            data.pxl_import_nonce = pxlImportReliability.nonce;
            options.data = $.param(data);
        }
    });

    function prepareManualDownload() {
        var link = $('<a>').attr('href', pxlImportReliability.demoBaseUrl + encodeURIComponent(demoId) + '.zip')
            .text(pxlImportReliability.manualDownload);
        $('.link-download-demo-manual').empty().append(link);
        $('.pxl-form-upload-demo').show();
    }

    // Older themes render ID-based popups from templates; newer themes keep
    // class-based popups in the document. Support both without theme updates.
    function showOptions() {
        if (!$('.pxl-demo-content').length && !$('#pxl-popup').length) {
            $(document.body).append($('#tmpl-demo-popup').html());
        }
        $('.pxl-demo-content').addClass('active');
        $('#pxl-popup').addClass('is-active').show();
    }

    function showProgress() {
        if (!$('.pxl-progress-popup, #pxl-progress-popup').length) {
            $(document.body).append($('#tmpl-demo-import-modules').html());
        }
        $('.pxl-progress-popup').addClass('active');
        $('#pxl-progress-popup').addClass('is-active').show();
    }

    function uploadDemo(button) {
        if (uploading || !demoId) { return; }
        var form = $(button).closest('.pxl-form-upload-demo');
        var input = form.find('input[name="demo_filename"]')[0];
        var file = input && input.files && input.files[0];
        form.find('.err').remove();
        function error(message) {
            $('<p>').addClass('err').text(message).appendTo(form);
        }
        if (!file || !/\.zip$/i.test(file.name)) {
            error(pxlImportReliability.chooseZip);
            return;
        }
        if (pxlImportReliability.maxUploadSize && file.size > pxlImportReliability.maxUploadSize) {
            error(pxlImportReliability.uploadTooLarge);
            return;
        }
        var data = new FormData();
        data.append('file', file);
        data.append('action', 'pxlart_upload_demo_manual');
        data.append('demo_id', demoId);
        data.append('pxl_import_nonce', pxlImportReliability.nonce);
        uploading = true;
        $(button).addClass('loading').prop('disabled', true);
        $.ajax({
            url: pxlImportReliability.ajaxUrl, type: 'POST', data: data,
            processData: false, contentType: false, dataType: 'text', timeout: 180000
        }).done(function (response) {
            if (String(response).trim() === '1') {
                $('.pxl-demo-error-confirm').removeClass('is-active');
                showOptions();
            } else {
                error(String(response).trim() === '3' ? pxlImportReliability.uploadTooLarge : pxlImportReliability.uploadFailed);
            }
        }).fail(function (response) {
            error(response.status === 403 ? pxlImportReliability.sessionExpired : pxlImportReliability.uploadFailed);
        }).always(function () {
            uploading = false;
            $(button).removeClass('loading').prop('disabled', false);
        });
    }

    function responseError(response) {
        try {
            var json = typeof response === 'string' ? JSON.parse(response) : response;
            if (json && json.success === true) {
                return '';
            }
            if (json && json.data && typeof json.data.message === 'string') {
                return json.data.message;
            }
        } catch (ignore) {}
        return pxlImportReliability.failed;
    }

    function request(action, data) {
        return $.ajax({
            url: pxlImportReliability.ajaxUrl,
            type: 'POST',
            dataType: 'text',
            data: $.extend({ action: action, demo: demoId, run_id: runId }, data || {})
        }).then(function (response) {
            var error = responseError(response);
            return error ? $.Deferred().reject({ responseText: error }).promise() : response;
        });
    }

    function showFailure(message, retry) {
        running = false;
        try {
            var failure = typeof message === 'string' ? JSON.parse(message) : message;
            if (failure && failure.data && typeof failure.data.message === 'string') {
                message = failure.data.message;
            }
        } catch (ignore) {}
        if (typeof message === 'string' && /^\s*</.test(message)) {
            var errorPage = new DOMParser().parseFromString(message, 'text/html');
            message = errorPage.title || pxlImportReliability.failed;
        }
        var decoder = document.createElement('textarea');
        decoder.innerHTML = String(message || pxlImportReliability.failed);
        var safe = $('<div>').text(decoder.value).html();
        $('.pxl-imp-progress .pxl-import-reliability-error').remove();
        $('.pxl-imp-progress').append(
            '<div class="pxl-import-reliability-error notice notice-error"><p>' + safe + '</p>' +
            '<button type="button" class="button button-primary pxl-import-retry">' + pxlImportReliability.retry + '</button></div>'
        );
        $('.pxl-import-retry').one('click', function () {
            $(this).closest('.pxl-import-reliability-error').remove();
            running = true;
            retry();
        });
    }

    function runSteps(options, cropImage, index) {
        if (index >= options.length) {
            if (cropImage === 'yes') {
                runCropBatch(options, index, 0);
                return;
            }
            request('pxlart_import_finish', { crop_img: cropImage }).done(function () {
                $('.pxl-loader, #pxl-loader').parent().css('width', '100%');
                $('.pxl-loader, #pxl-loader').text('100%');
                $('.pxl-imp-progress').append('<h4>' + pxlImportReliability.done + '</h4>');
                window.setTimeout(function () { window.location.assign(pxlImportReliability.completedUrl); }, 1500);
            }).fail(function (xhr) {
                showFailure(xhr.responseText, function () { runSteps(options, cropImage, index); });
            });
            return;
        }

        var action = 'pxlart_' + options[index];
        request(action, {
            content: $('#pxl-imp-content, #pxl-imp-all').filter(function () { return this.checked; }).length ? 1 : 0,
            media: $('#pxl-imp-media').is(':checked') ? 1 : 0
        }).done(function () {
            var progress = Math.ceil(((index + 1) * 100) / (options.length + 1));
            $('.pxl-loader, #pxl-loader').parent().css('width', progress + '%');
            $('.pxl-loader, #pxl-loader').text(progress + '%');
            runSteps(options, cropImage, index + 1);
        }).fail(function (xhr) {
            showFailure(xhr.responseText, function () { runSteps(options, cropImage, index); });
        });
    }

    function runCropBatch(options, index, offset) {
        request('pxlart_import_crop_images', { offset: offset }).done(function (response) {
            var data = JSON.parse(response).data;
            if (!data || typeof data.done !== 'boolean' || typeof data.offset !== 'number' ||
                typeof data.total !== 'number' || (!data.done && data.offset <= offset)) {
                showFailure(pxlImportReliability.failed, function () { runCropBatch(options, index, offset); });
                return;
            }
            var fraction = Math.min(1, data.offset / Math.max(1, data.total));
            var progress = Math.min(99, Math.ceil(((index + fraction) * 100) / (options.length + 1)));
            $('.pxl-loader, #pxl-loader').parent().css('width', progress + '%');
            $('.pxl-loader, #pxl-loader').text(progress + '%');
            if (data.done) {
                runSteps(options, 'no', index);
            } else {
                runCropBatch(options, index, data.offset);
            }
        }).fail(function (xhr) {
            showFailure(xhr.responseText, function () { runCropBatch(options, index, offset); });
        });
    }

    function startImport(button) {
        if (running || !demoId) {
            return;
        }
        running = true;
        if (!runId) {
            runId = String(Date.now()) + '-' + Math.random().toString(36).slice(2);
        }
        var $popup = $(button).closest('.pxl-demo-content, #pxl-popup');
        var options = [];
        $popup.find('.pxl-imp-opt input[type=checkbox]').each(function () {
            if (this.checked) { options.push(this.value); }
        });
        if (!options.length) {
            running = false;
            window.alert(pxlImportReliability.select);
            return;
        }
        var cropImage = $popup.find('.pxl-imp-opt-crop :checked').length ? 'yes' : 'no';
        var skipPosts = $popup.find('.pxl-imp-opt-skip-posts :checked').length ? 'yes' : 'no';

        $popup.removeClass('active is-active');
        showProgress();
        $('.pxl-loader, #pxl-loader').parent().css('width', '1%');
        $('.pxl-loader, #pxl-loader').text('1%');

        request('pxlart_import_start', { skip_posts: skipPosts }).done(function () {
            runSteps(options, cropImage, 0);
        }).fail(function (xhr) {
            showFailure(xhr.responseText, function () {
                running = false;
                startImport(button);
            });
        });
    }

    document.addEventListener('click', function (event) {
        var uploadButton = event.target.closest && event.target.closest('.pxl-form-upload-demo .btn-upload');
        if (uploadButton) {
            event.preventDefault();
            event.stopImmediatePropagation();
            uploadDemo(uploadButton);
            return;
        }
        var closeButton = event.target.closest && event.target.closest('.pxl-imp-popup-close');
        if (closeButton) {
            $('.pxl-demo-content').removeClass('active');
            $('#pxl-popup').remove();
            return;
        }

        var demoButton = event.target.closest && event.target.closest('.pxl-popup-import');
        if (demoButton) {
            demoId = demoButton.getAttribute('data-demo-id') || '';
            runId = '';
            return;
        }
        var importButton = event.target.closest && event.target.closest('.pxl-import-btn');
        if (!importButton) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        startImport(importButton);
    }, true);
})(jQuery);
