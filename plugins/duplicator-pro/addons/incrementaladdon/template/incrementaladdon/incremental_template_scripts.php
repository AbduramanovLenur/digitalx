<?php

/**
 * Template for Incremental Backup Template Scripts (Settings tab)
 *
 * Drives the three-state table list and the path filter list, and serializes
 * both into the hidden form fields on submit: excluded tables/paths go to the
 * core template fields, unwatched ones to the incremental change-detection lists.
 */

defined('ABSPATH') || defined('DUPXABSPATH') || exit;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */
?>

<script>
    jQuery(document).ready(function($) {
        DupliJs.IncrementalTemplate = {
            l10n: {
                tablesSummary: <?php echo wp_json_encode(
                    /* translators: %1$s: total tables, %2$s: backed up, %3$s: unwatched, %4$s: excluded */
                    __('%1$s tables · %2$s backed up · %3$s unwatched · %4$s excluded', 'duplicator-pro')
                ); ?>,
                tablesSummaryFiltered: <?php echo wp_json_encode(
                    /* translators: %1$s: matching tables, %2$s: total tables, %3$s: backed up, %4$s: unwatched, %5$s: excluded */
                    __('%1$s of %2$s tables shown · %3$s backed up · %4$s unwatched · %5$s excluded', 'duplicator-pro')
                ); ?>,
                excludedSize: <?php echo wp_json_encode(
                    /* translators: %s: human readable size, e.g. 56.13 MB */
                    __('%s left out of the backup', 'duplicator-pro')
                ); ?>,
                nothingExcluded: <?php echo wp_json_encode(__('Nothing left out of the backup', 'duplicator-pro')); ?>,
                byteUnits: <?php echo wp_json_encode(['B', 'KB', 'MB', 'GB', 'TB']); ?>
            },

            init: function() {
                this.initTables();
                this.initPaths();
                this.refreshTables();

                $('#dupli-inc-template-form').on('submit', function() {
                    DupliJs.IncrementalTemplate.serialize();
                });
            },

            // ---- Shared helpers ----------------------------------------------

            /**
             * Fill %s / %1$s placeholders of a translated string.
             *
             * @param {string}   tpl    Translated string
             * @param {string[]} values Replacements, in placeholder order
             * @returns {string} The filled string
             */
            format: function(tpl, values) {
                var auto = 0;
                return String(tpl).replace(/%(?:(\d+)\$)?s/g, function(match, index) {
                    var i = index ? Number(index) - 1 : auto++;
                    return values[i] === undefined ? match : values[i];
                });
            },

            /**
             * @param {number} bytes Size in bytes
             * @returns {string} The size with its unit, e.g. "56.13 MB"
             */
            formatBytes: function(bytes) {
                var units = this.l10n.byteUnits;
                var size = Number(bytes) || 0;
                var unit = 0;

                while (size >= 1024 && unit < units.length - 1) {
                    size /= 1024;
                    unit++;
                }

                return (unit === 0 ? Math.round(size).toLocaleString() : size.toFixed(2)) + ' ' + units[unit];
            },

            /**
             * Move the row to a state and mirror it onto the segmented control:
             * the selected option carries the tone, the checked ARIA state and
             * the only reachable tab stop of the group.
             *
             * @param {jQuery} $row  Path or table row
             * @param {string} state One of include, unwatched, exclude
             */
            setRowState: function($row, state) {
                var matched = false;

                $row.data('state', state)
                    .removeClass('dupli-inc-state-include dupli-inc-state-unwatched dupli-inc-state-exclude')
                    .addClass('dupli-inc-state-' + state);

                $row.find('.dupli-inc-seg button').each(function() {
                    var on = String($(this).data('state')) === String(state);
                    matched = matched || on;
                    $(this)
                        .toggleClass('on', on)
                        .attr('aria-checked', on ? 'true' : 'false')
                        .attr('tabindex', on ? 0 : -1);
                });

                // A group with nothing checked would drop out of the tab order.
                if (!matched) {
                    $row.find('.dupli-inc-seg button').not(':disabled').first().attr('tabindex', 0);
                }
            },

            /**
             * Left/right arrows walk the enabled options of a segmented control,
             * as a radio group is expected to.
             *
             * @param {jQuery}   $scope    Container the rows live in
             * @param {string}   rowSelect Row selector
             * @param {Function} [onChange] Called after the state is applied
             */
            initSegKeys: function($scope, rowSelect, onChange) {
                var self = this;

                $scope.on('keydown', '.dupli-inc-seg', function(e) {
                    if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].indexOf(e.key) === -1) {
                        return;
                    }
                    var $seg = $(this);
                    var $row = $seg.closest(rowSelect);
                    if ($row.hasClass('dupli-inc-row-locked')) {
                        return;
                    }
                    var states = $seg.find('button').not(':disabled').map(function() {
                        return String($(this).data('state'));
                    }).get();
                    if (states.length < 2) {
                        return;
                    }
                    e.preventDefault();

                    var current = states.indexOf(String($row.data('state')));
                    var forward = (e.key === 'ArrowRight' || e.key === 'ArrowDown');
                    var next = current === -1 ?
                        states[0] :
                        states[(current + (forward ? 1 : states.length - 1)) % states.length];

                    self.setRowState($row, next);
                    if (onChange) {
                        onChange();
                    }

                    window.requestAnimationFrame(function() {
                        var checked = $seg.find('[aria-checked="true"]').get(0);
                        if (checked) {
                            checked.focus();
                        }
                    });
                });
            },

            // ---- Tables ----------------------------------------------------

            initTables: function() {
                var self = this;
                var $body = $('#dupli-inc-tables-body');

                $body.on('click', '.dupli-inc-seg button', function() {
                    var $row = $(this).closest('.dupli-inc-table-row');
                    if (this.disabled || self.isRowLocked($row)) {
                        return;
                    }
                    self.setRowState($row, $(this).data('state'));
                    self.refreshTables();
                });

                this.initSegKeys($body, '.dupli-inc-table-row', function() {
                    self.refreshTables();
                });

                $('#dupli-inc-table-search').on('input', function() {
                    self.refreshTables();
                });

                $('.dupli-inc-tables-bulk').on('click', function() {
                    var state = $(this).data('bulk-state');
                    $body.find('.dupli-inc-table-row').not('.no-display').each(function() {
                        var $row = $(this);
                        if (self.isRowLocked($row)) {
                            return;
                        }
                        // Required tables can never be watched, so they stop at Unwatch.
                        if (state === 'include' && $row.data('required') === 1) {
                            self.setRowState($row, 'unwatched');
                            return;
                        }
                        // WordPress core tables can never be excluded, so they keep their state.
                        if (state === 'exclude' && $row.data('core-locked') === 1) {
                            return;
                        }
                        self.setRowState($row, state);
                    });
                    self.refreshTables();
                });

                $('#db-prefix-filter').on('change', function() {
                    self.applyForcedStates('no-prefix', this.checked);
                });
                $('#db-prefix-sub-filter').on('change', function() {
                    self.applyForcedStates('missing-subsite', this.checked);
                });

                this.applyForcedStates('no-prefix', $('#db-prefix-filter').is(':checked'));
                this.applyForcedStates('missing-subsite', $('#db-prefix-sub-filter').is(':checked'));
            },

            /**
             * @param {jQuery} $row Table row
             * @returns {boolean} Whether a prefix/subsite filter pins the row to Exclude
             */
            isRowLocked: function($row) {
                return ($row.data('no-prefix') === 1 && $('#db-prefix-filter').is(':checked')) ||
                    ($row.data('missing-subsite') === 1 && $('#db-prefix-sub-filter').is(':checked'));
            },

            /**
             * Pin every row the prefix/subsite filter covers to Exclude while the
             * filter is on; the release restores the state the row had when it was
             * pinned. A row never pinned this session keeps its saved state.
             *
             * @param {string}  dataKey Row data attribute without the data- prefix
             * @param {boolean} locked  Whether the filter checkbox is checked
             */
            applyForcedStates: function(dataKey, locked) {
                var self = this;
                $('#dupli-inc-tables-body .dupli-inc-table-row').each(function() {
                    var $row = $(this);
                    if ($row.data(dataKey) !== 1) {
                        return;
                    }
                    $row.toggleClass('dupli-inc-row-locked', self.isRowLocked($row));
                    if (locked) {
                        if ($row.data('pinned-state') === undefined) {
                            $row.data('pinned-state', $row.data('state'));
                        }
                        self.setRowState($row, 'exclude');
                    } else if (!self.isRowLocked($row) && $row.data('pinned-state') !== undefined) {
                        self.setRowState($row, $row.data('pinned-state'));
                        $row.removeData('pinned-state');
                    }
                });
                this.refreshTables();
            },

            /**
             * Apply the search to the rows and restate the footer: how many tables
             * are shown, how they are split across the three behaviors, and how
             * much data the excluded ones keep out of the backup.
             */
            refreshTables: function() {
                var needle = String($('#dupli-inc-table-search').val() || '').trim().toLowerCase();
                var total = 0;
                var visible = 0;
                var unwatched = 0;
                var excluded = 0;
                var excludedBytes = 0;

                $('#dupli-inc-tables-body .dupli-inc-table-row').each(function() {
                    var $row = $(this);
                    var state = String($row.data('state'));

                    total++;
                    if (state === 'unwatched') {
                        unwatched++;
                    } else if (state === 'exclude') {
                        excluded++;
                        excludedBytes += Number($row.data('size-bytes')) || 0;
                    }

                    var match = needle === '' ||
                        String($row.data('table')).toLowerCase().indexOf(needle) !== -1;
                    $row.toggleClass('no-display', !match);
                    if (match) {
                        visible++;
                    }
                });

                var backedUp = total - unwatched - excluded;
                var counts = [
                    backedUp.toLocaleString(),
                    unwatched.toLocaleString(),
                    excluded.toLocaleString()
                ];

                $('#dupli-inc-tables-summary').text(
                    needle === '' ?
                    this.format(this.l10n.tablesSummary, [total.toLocaleString()].concat(counts)) :
                    this.format(
                        this.l10n.tablesSummaryFiltered,
                        [visible.toLocaleString(), total.toLocaleString()].concat(counts)
                    )
                );

                $('#dupli-inc-tables-size-summary').text(
                    excludedBytes > 0 ?
                    this.format(this.l10n.excludedSize, [this.formatBytes(excludedBytes)]) :
                    this.l10n.nothingExcluded
                );
            },

            // ---- Path filter list --------------------------------------------

            initPaths: function() {
                var self = this;
                var $list = $('#dupli-inc-path-list');

                $list.on('click', '.dupli-inc-seg button', function() {
                    self.setRowState($(this).closest('.dupli-inc-path-row'), $(this).data('state'));
                });

                this.initSegKeys($list, '.dupli-inc-path-row');

                $list.on('click', '.dupli-inc-path-remove', function() {
                    $(this).closest('.dupli-inc-path-row').remove();
                });

                // Enter would submit the whole form from a row field
                $list.on('keydown', '.dupli-inc-path-input', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        self.addPathRow('');
                    }
                });

                $('#dupli-inc-add-path').on('click', function() {
                    self.addPathRow('');
                });

                $('.dupli-inc-chip[data-inc-filter-path]').on('click', function() {
                    self.addPathRow(String($(this).data('inc-filter-path')));
                });

                $('#dupli-inc-clear-paths').on('click', function() {
                    $list.find('.dupli-inc-path-row').remove();
                });
            },

            /**
             * Append a row, as Unwatch: the path keeps being backed up, it just
             * stops triggering snapshots.
             *
             * @param {string} path Prefilled path, empty for a blank row
             */
            addPathRow: function(path) {
                var $row = $($('#dupli-inc-path-row-tpl').html().trim());
                var $input = $row.find('.dupli-inc-path-input').val(path);

                $('#dupli-inc-path-list .dupli-inc-list-empty').before($row);
                $input.trigger('focus');
                $row.get(0).scrollIntoView({
                    block: 'nearest'
                });
            },

            // ---- Form serialization -----------------------------------------

            serialize: function() {
                var excludedTables = [];
                var unwatchedTables = [];

                $('#dupli-inc-tables-body .dupli-inc-table-row').each(function() {
                    var $row = $(this);
                    var state = $row.data('state');
                    if (state === 'exclude') {
                        excludedTables.push($row.data('table'));
                    } else if (state === 'unwatched' && $row.data('required') !== 1) {
                        unwatchedTables.push($row.data('table'));
                    }
                });

                var excludedPaths = [];
                var unwatchedPaths = [];

                // Duplicates are dropped on save
                $('#dupli-inc-path-list .dupli-inc-path-row').each(function() {
                    var path = String($(this).find('.dupli-inc-path-input').val() || '').trim();
                    if (path === '') {
                        return;
                    }
                    if ($(this).data('state') === 'unwatched') {
                        unwatchedPaths.push(path);
                    } else {
                        excludedPaths.push(path);
                    }
                });

                $('#dupli-inc-dbtables-list').val(excludedTables.join(','));
                $('#dupli-inc-unwatched-tables').val(unwatchedTables.join(','));
                $('#dupli-inc-filter-paths').val(excludedPaths.join(';'));
                $('#dupli-inc-unwatched-paths').val(unwatchedPaths.join(';'));
            }
        };

        DupliJs.IncrementalTemplate.init();
    });
</script>
