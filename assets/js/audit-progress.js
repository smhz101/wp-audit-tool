/**
 * WP Audit Tool - Admin Progress Tracking
 *
 * Handles real-time audit progress via AJAX/REST API
 */

(function ($) {
  'use strict';

  const WPAuditProgress = {
    // State
    isRunning: false,
    startTime: null,
    pollInterval: null,
    completedSteps: [],

    // Polling control
    isPolling: false,
    pollDelay: 1000, // Start with 1 second
    minPollDelay: 1000,
    maxPollDelay: 15000,
    consecutiveErrors: 0,
    maxConsecutiveErrors: 5,

    // Elements
    $startBtn: null,
    $cancelBtn: null,
    $resumeBtn: null,
    $progressSection: null,
    $stepsSection: null,
    $resultsSection: null,
    $logSection: null,

    /**
     * Initialize
     */
    init: function () {
      this.cacheElements();
      this.bindEvents();
      this.initializeStepsList();
      this.checkExistingAudit();
    },

    /**
     * Cache DOM elements
     */
    cacheElements: function () {
      this.$startBtn = $('#wp-audit-start');
      this.$cancelBtn = $('#wp-audit-cancel');
      this.$resumeBtn = $('#wp-audit-resume');
      this.$progressSection = $('#wp-audit-progress-section');
      this.$stepsSection = $('#wp-audit-steps-section');
      this.$resultsSection = $('#wp-audit-results-section');
      this.$logSection = $('#wp-audit-log');
    },

    /**
     * Bind events
     */
    bindEvents: function () {
      this.$startBtn.on('click', this.startAudit.bind(this));
      this.$cancelBtn.on('click', this.cancelAudit.bind(this));
      this.$resumeBtn.on('click', this.resumeAudit.bind(this));
    },

    /**
     * Initialize steps list
     */
    initializeStepsList: function () {
      const $stepsList = $('#wp-audit-steps-list');
      $stepsList.empty();

      $.each(wpAudit.steps, function (key, step) {
        $stepsList.append(
          '<li class="wp-audit-step" data-step="' +
            key +
            '">' +
            '<span class="wp-audit-step-icon dashicons dashicons-minus"></span>' +
            '<span class="wp-audit-step-label">' +
            step.label +
            '</span>' +
            '<span class="wp-audit-step-status">Pending</span>' +
            '</li>'
        );
      });
    },

    /**
     * Check for existing audit
     */
    checkExistingAudit: function () {
      $.ajax({
        url: wpAudit.restUrl + '/status',
        method: 'GET',
        beforeSend: function (xhr) {
          xhr.setRequestHeader('X-WP-Nonce', wpAudit.nonce);
        },
        success: function (response) {
          if (response.status === 'running') {
            WPAuditProgress.resumeAudit(response);
          }
        },
      });
    },

    /**
     * Start audit
     */
    startAudit: function (e) {
      e.preventDefault();

      if (this.isRunning) {
        return;
      }

      // Disable start button
      this.$startBtn.prop('disabled', true).text('Starting...');
      this.$cancelBtn.show();

      // Show progress sections
      this.$progressSection.slideDown();
      this.$stepsSection.slideDown();
      this.$resultsSection.slideUp();

      // Reset UI
      this.resetProgress();
      this.log('Initializing audit...');

      // Start audit
      $.ajax({
        url: wpAudit.restUrl + '/start',
        method: 'POST',
        beforeSend: function (xhr) {
          xhr.setRequestHeader('X-WP-Nonce', wpAudit.nonce);
        },
        success: function (response) {
          if (response.success) {
            WPAuditProgress.log('Audit started successfully');
            WPAuditProgress.startPolling();
          } else {
            WPAuditProgress.handleError(
              'Failed to start audit: ' + (response.message || 'Unknown error')
            );
          }
        },
        error: function (xhr) {
          WPAuditProgress.handleError('AJAX error: ' + xhr.statusText);
        },
      });
    },

    /**
     * Resume existing audit
     */
    resumeAudit: function (state) {
      // Reset error counters
      this.consecutiveErrors = 0;
      this.pollDelay = this.minPollDelay;

      this.log('Resuming existing audit...');

      this.$startBtn.prop('disabled', true).text('Audit Running...');
      this.$cancelBtn.show();
      this.$resumeBtn.hide();
      this.$progressSection.slideDown();
      this.$stepsSection.slideDown();

      // Update progress
      if (typeof state === 'object' && state.progress !== undefined) {
        this.updateProgress(state.progress, state.current_step);

        // Mark completed steps
        if (state.completed_steps) {
          state.completed_steps.forEach(function (step) {
            WPAuditProgress.markStepComplete(step);
          });
        }
      }

      this.startPolling();
    },

    /**
     * Start polling for progress
     */
    startPolling: function () {
      this.isRunning = true;
      this.startTime = Date.now();
      this.consecutiveErrors = 0;
      this.pollDelay = this.minPollDelay;

      // Update elapsed time
      this.updateElapsedTime();
      setInterval(this.updateElapsedTime.bind(this), 1000);

      // Start polling with exponential backoff
      this.scheduleNextPoll();
    },

    /**
     * Schedule next poll with current delay
     */
    scheduleNextPoll: function () {
      if (this.pollInterval) {
        clearTimeout(this.pollInterval);
      }

      this.pollInterval = setTimeout(this.pollProgress.bind(this), this.pollDelay);
    },

    /**
     * Poll for progress
     */
    pollProgress: function () {
      // Prevent parallel requests
      if (this.isPolling) {
        this.log('Skipping poll - previous request still pending', 'warning');
        this.scheduleNextPoll();
        return;
      }

      this.isPolling = true;

      $.ajax({
        url: wpAudit.restUrl + '/step',
        method: 'POST',
        timeout: 30000, // 30 second timeout
        beforeSend: function (xhr) {
          xhr.setRequestHeader('X-WP-Nonce', wpAudit.nonce);
        },
        success: function (response) {
          WPAuditProgress.isPolling = false;

          // Reset error counters on success
          WPAuditProgress.consecutiveErrors = 0;
          WPAuditProgress.pollDelay = WPAuditProgress.minPollDelay;

          if (response.completed) {
            WPAuditProgress.handleCompletion(response);
          } else if (response.success) {
            WPAuditProgress.handleStepComplete(response);
            // Continue polling
            if (WPAuditProgress.isRunning) {
              WPAuditProgress.scheduleNextPoll();
            }
          } else {
            WPAuditProgress.handleStepError(response);
            // Continue polling even on step error
            if (WPAuditProgress.isRunning) {
              WPAuditProgress.scheduleNextPoll();
            }
          }
        },
        error: function (xhr, status, error) {
          WPAuditProgress.isPolling = false;
          WPAuditProgress.consecutiveErrors++;

          // Exponential backoff: 1s → 2s → 4s → 8s → 15s (max)
          WPAuditProgress.pollDelay = Math.min(
            WPAuditProgress.pollDelay * 2,
            WPAuditProgress.maxPollDelay
          );

          const errorMsg =
            'Polling error (' +
            WPAuditProgress.consecutiveErrors +
            '/' +
            WPAuditProgress.maxConsecutiveErrors +
            '): ' +
            (error || status || 'Unknown error');
          WPAuditProgress.log(errorMsg, 'warning');

          // Check if max errors reached
          if (WPAuditProgress.consecutiveErrors >= WPAuditProgress.maxConsecutiveErrors) {
            WPAuditProgress.handlePermanentFailure();
          } else {
            // Retry with backoff
            WPAuditProgress.log('Retrying in ' + WPAuditProgress.pollDelay / 1000 + 's...', 'info');
            WPAuditProgress.scheduleNextPoll();
          }
        },
      });
    },

    /**
     * Handle permanent polling failure
     */
    handlePermanentFailure: function () {
      clearTimeout(this.pollInterval);
      this.isRunning = false;

      this.log('✗ Audit polling failed after ' + this.maxConsecutiveErrors + ' attempts', 'error');
      this.log(
        'The audit may still be running on the server. Click "Resume Audit" to try reconnecting.',
        'info'
      );

      this.$startBtn.prop('disabled', true);
      this.$cancelBtn.hide();
      this.$resumeBtn.show();
      $('#wp-audit-status-text').text('Connection Lost').addClass('wp-audit-status-error');
    },

    /**
     * Handle step completion
     */
    handleStepComplete: function (response) {
      this.updateProgress(response.progress, response.step);

      // Only mark complete if not continuing
      if (!response.continue) {
        this.markStepComplete(response.step);
        this.log('✓ ' + response.step_label + ' completed (' + response.execution_time + 's)');
      } else {
        // Step is multi-phase and continuing
        this.log('↻ ' + response.step_label + ' in progress... (' + (response.message || '') + ')');
      }
    },

    /**
     * Handle step error
     */
    handleStepError: function (response) {
      if (response.step) {
        this.markStepError(response.step);
        this.log(
          '✗ Error in ' + response.step + ': ' + (response.error || 'Unknown error'),
          'error'
        );
      }
      // Continue to next step even on error
    },

    /**
     * Handle audit completion
     */
    handleCompletion: function (response) {
      clearTimeout(this.pollInterval);
      this.isRunning = false;

      this.updateProgress(100, '');
      this.log('✓ Audit completed successfully in ' + (response.duration || 'unknown time'));

      // Update UI
      $('#wp-audit-status-text').text('Completed').addClass('wp-audit-status-success');
      $('#wp-audit-current-step').text('All steps complete');
      this.$startBtn.prop('disabled', false).text('Start New Audit');
      this.$cancelBtn.hide();
      this.$resumeBtn.hide();

      // Show results
      this.displayResults(response);
    },

    /**
     * Cancel audit
     */
    cancelAudit: function (e) {
      e.preventDefault();

      if (!confirm('Are you sure you want to cancel the running audit?')) {
        return;
      }

      $.ajax({
        url: wpAudit.restUrl + '/cancel',
        method: 'POST',
        beforeSend: function (xhr) {
          xhr.setRequestHeader('X-WP-Nonce', wpAudit.nonce);
        },
        success: function () {
          clearTimeout(WPAuditProgress.pollInterval);
          WPAuditProgress.isRunning = false;
          WPAuditProgress.log('Audit cancelled by user');
          WPAuditProgress.$startBtn.prop('disabled', false).text('Start New Audit');
          WPAuditProgress.$cancelBtn.hide();
          WPAuditProgress.$resumeBtn.hide();
          $('#wp-audit-status-text').text('Cancelled');
        },
      });
    },

    /**
     * Update progress bar
     */
    updateProgress: function (progress, currentStep) {
      $('#wp-audit-progress-fill').css('width', progress + '%');
      $('#wp-audit-progress-text').text(progress + '%');
      $('#wp-audit-status-text').text('Running');

      if (currentStep) {
        const stepLabel = wpAudit.steps[currentStep]
          ? wpAudit.steps[currentStep].label
          : currentStep;
        $('#wp-audit-current-step').text(stepLabel);
        this.markStepRunning(currentStep);
      }
    },

    /**
     * Mark step as running
     */
    markStepRunning: function (step) {
      $('.wp-audit-step[data-step="' + step + '"]')
        .removeClass('wp-audit-step-pending wp-audit-step-complete wp-audit-step-error')
        .addClass('wp-audit-step-running')
        .find('.wp-audit-step-icon')
        .removeClass('dashicons-minus dashicons-yes dashicons-no')
        .addClass('dashicons-update');

      $('.wp-audit-step[data-step="' + step + '"] .wp-audit-step-status').text('Running...');
    },

    /**
     * Mark step as complete
     */
    markStepComplete: function (step) {
      $('.wp-audit-step[data-step="' + step + '"]')
        .removeClass('wp-audit-step-pending wp-audit-step-running wp-audit-step-error')
        .addClass('wp-audit-step-complete')
        .find('.wp-audit-step-icon')
        .removeClass('dashicons-minus dashicons-update dashicons-no')
        .addClass('dashicons-yes');

      $('.wp-audit-step[data-step="' + step + '"] .wp-audit-step-status').text('Complete');

      if (this.completedSteps.indexOf(step) === -1) {
        this.completedSteps.push(step);
      }
    },

    /**
     * Mark step as error
     */
    markStepError: function (step) {
      $('.wp-audit-step[data-step="' + step + '"]')
        .removeClass('wp-audit-step-pending wp-audit-step-running wp-audit-step-complete')
        .addClass('wp-audit-step-error')
        .find('.wp-audit-step-icon')
        .removeClass('dashicons-minus dashicons-update dashicons-yes')
        .addClass('dashicons-no');

      $('.wp-audit-step[data-step="' + step + '"] .wp-audit-step-status').text('Error');
    },

    /**
     * Reset progress
     */
    resetProgress: function () {
      this.completedSteps = [];
      $('#wp-audit-progress-fill').css('width', '0%');
      $('#wp-audit-progress-text').text('0%');
      $('#wp-audit-status-text').text('Starting...');
      $('#wp-audit-current-step').text('Initializing...');
      $('#wp-audit-elapsed-time').text('0s');
      this.$logSection.empty();

      // Reset steps
      $('.wp-audit-step')
        .removeClass('wp-audit-step-running wp-audit-step-complete wp-audit-step-error')
        .addClass('wp-audit-step-pending')
        .find('.wp-audit-step-icon')
        .removeClass('dashicons-update dashicons-yes dashicons-no')
        .addClass('dashicons-minus');

      $('.wp-audit-step .wp-audit-step-status').text('Pending');
    },

    /**
     * Update elapsed time
     */
    updateElapsedTime: function () {
      if (!this.startTime) return;

      const elapsed = Math.floor((Date.now() - this.startTime) / 1000);
      const minutes = Math.floor(elapsed / 60);
      const seconds = elapsed % 60;

      $('#wp-audit-elapsed-time').text((minutes > 0 ? minutes + 'm ' : '') + seconds + 's');
    },

    /**
     * Display results
     */
    displayResults: function (response) {
      this.$resultsSection.slideDown();

      // Fetch full results
      $.ajax({
        url: wpAudit.restUrl + '/results',
        method: 'GET',
        beforeSend: function (xhr) {
          xhr.setRequestHeader('X-WP-Nonce', wpAudit.nonce);
        },
        success: function (data) {
          if (data && data.executive_summary) {
            WPAuditProgress.renderSummary(data.executive_summary);
          }

          if (response.report_files) {
            WPAuditProgress.renderReportLinks(response.report_files);
          }
        },
      });
    },

    /**
     * Render summary
     */
    renderSummary: function (summary) {
      const $summary = $('#wp-audit-results-summary');
      $summary.html(
        '<div class="wp-audit-summary-grid">' +
          '<div class="wp-audit-summary-card">' +
          '<div class="wp-audit-summary-label">Database Size</div>' +
          '<div class="wp-audit-summary-value">' +
          (summary.database_size.total_gb || '0') +
          ' GB</div>' +
          '</div>' +
          '<div class="wp-audit-summary-card">' +
          '<div class="wp-audit-summary-label">Health Score</div>' +
          '<div class="wp-audit-summary-value">' +
          (summary.health_score || '0') +
          '/100</div>' +
          '</div>' +
          '<div class="wp-audit-summary-card">' +
          '<div class="wp-audit-summary-label">Risk Level</div>' +
          '<div class="wp-audit-summary-value wp-audit-risk-' +
          (summary.risk_level || 'low').toLowerCase() +
          '">' +
          (summary.risk_level || 'Unknown') +
          '</div>' +
          '</div>' +
          '<div class="wp-audit-summary-card">' +
          '<div class="wp-audit-summary-label">Potential Savings</div>' +
          '<div class="wp-audit-summary-value">' +
          (summary.potential_savings.gb || '0') +
          ' GB</div>' +
          '</div>' +
          '</div>'
      );
    },

    /**
     * Render report links
     */
    renderReportLinks: function (reportFiles) {
      const contentUrl = wpAudit.contentUrl || '/wp-content';

      // Main HTML report
      if (reportFiles.html || reportFiles.report_html) {
        const htmlPath = reportFiles.html || reportFiles.report_html;
        const htmlUrl = htmlPath.replace(/^.*wp-content/, contentUrl);
        $('#wp-audit-download-html').attr('href', htmlUrl).show();
      }

      // Appendix HTML
      if (reportFiles.appendix_html) {
        const appendixUrl = reportFiles.appendix_html.replace(/^.*wp-content/, contentUrl);
        const $appendixBtn = $('<a>')
          .attr('href', appendixUrl)
          .attr('target', '_blank')
          .addClass('button')
          .text('View Appendix (Raw Data)')
          .css('margin-left', '10px');
        $('#wp-audit-download-html').after($appendixBtn);
      }

      // JSON reports
      if (reportFiles.json || reportFiles.report_json) {
        const jsonPath = reportFiles.json || reportFiles.report_json;
        const jsonUrl = jsonPath.replace(/^.*wp-content/, contentUrl);
        $('#wp-audit-download-json').attr('href', jsonUrl).show();
      }

      // Summary JSON
      if (reportFiles.summary_json) {
        const summaryUrl = reportFiles.summary_json.replace(/^.*wp-content/, contentUrl);
        const $summaryBtn = $('<a>')
          .attr('href', summaryUrl)
          .attr('target', '_blank')
          .addClass('button')
          .text('Download Summary JSON')
          .css('margin-left', '10px');
        $('#wp-audit-download-json').after($summaryBtn);
      }
    },

    /**
     * Log message
     */
    log: function (message, type) {
      type = type || 'info';
      const time = new Date().toLocaleTimeString();
      const className = 'wp-audit-log-' + type;

      this.$logSection.prepend(
        '<p class="wp-audit-log-entry ' +
          className +
          '">' +
          '<span class="wp-audit-log-time">' +
          time +
          '</span> ' +
          message +
          '</p>'
      );

      // Limit log entries
      if (this.$logSection.find('p').length > 50) {
        this.$logSection.find('p:last').remove();
      }
    },

    /**
     * Handle error
     */
    handleError: function (message) {
      this.log(message, 'error');

      if (this.isRunning) {
        clearTimeout(this.pollInterval);
        this.isRunning = false;
        this.$startBtn.prop('disabled', false).text('Start New Audit');
        this.$cancelBtn.hide();
        this.$resumeBtn.show();
        $('#wp-audit-status-text').text('Error').addClass('wp-audit-status-error');
      }
    },
  };

  // Initialize on document ready
  $(document).ready(function () {
    WPAuditProgress.init();
  });
})(jQuery);
