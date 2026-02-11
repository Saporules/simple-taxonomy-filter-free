jQuery(document).ready(function ($) {
    document.documentElement.style.setProperty('--stff-main', stff_data.primary_color);

    // Initialize each instance
    $('.stff-pro-container').each(function () {
        initSTFFInstance($(this));
    });

    function initSTFFInstance($container) {
        let state = {
            section: $container.data('section') || 'default',
            currentPage: 1,
            currentParent: '',
            currentSearch: '',
            activeCategories: [],
            activeTags: [],
            searchTimer: null
        };

        // Scoped Selectors
        const $select = $container.find('.stff-select');
        const $search = $container.find('.stff-input');
        const $grid = $container.find('.stff-grid');
        const $loader = $container.find('.stff-loader');
        const $loadMoreBtn = $container.find('.stff-load-more');
        const $loadMoreContainer = $container.find('.stff-load-more-container');
        const $noResults = $container.find('.stff-no-results');
        const $chipsWrapper = $container.find('#stff-chips-wrapper');
        const $tagsWrapper = $container.find('#stff-tags-wrapper');

        // Initial load
        updateChipVisibility($container, state);
        resetAndLoad($container, state);

        // Main Selector Change
        $select.on('change', function () {
            state.currentParent = $(this).val();
            state.activeCategories = [];
            $container.find('.stff-chip:not(.stff-tag-chip)').removeClass('active');
            updateChipVisibility($container, state);
            resetAndLoad($container, state);
        });

        // Chip Toggles
        $container.on('click', '.stff-chip', function () {
            const slug = $(this).data('slug');
            const isTag = $(this).hasClass('stff-tag-chip');
            $(this).toggleClass('active');

            if (isTag) {
                if ($(this).hasClass('active')) state.activeTags.push(slug);
                else state.activeTags = state.activeTags.filter(s => s !== slug);
            } else {
                if ($(this).hasClass('active')) state.activeCategories.push(slug);
                else state.activeCategories = state.activeCategories.filter(s => s !== slug);
            }
            resetAndLoad($container, state);
        });

        // Search Input
        $search.on('input', function () {
            clearTimeout(state.searchTimer);
            state.currentSearch = $(this).val();
            state.searchTimer = setTimeout(() => resetAndLoad($container, state), 500);
        });

        // Load More
        $loadMoreBtn.on('click', function () {
            state.currentPage++;
            loadProjects($container, state, true);
        });

        function updateChipVisibility($c, s) {
            const $wrap = $c.find('#stff-chips-wrapper');
            if (s.currentParent !== '') {
                $wrap.fadeIn();
                $c.find('.stff-subgroup:not(.stff-tag-chips)').hide();

                // Show related
                $c.find(`.stff-subgroup.stff-related-chips[data-parent="${s.currentParent}"]`).each(function () {
                    $(this).find('.stff-subgroup-title').hide();
                    $(this).show();
                });

                // Show unrelated
                $c.find('.stff-subgroup.stff-unrelated-chips').each(function () {
                    $(this).find('.stff-subgroup-title').show();
                    $(this).show();
                });
            } else {
                $wrap.hide();
                $c.find('.stff-subgroup:not(.stff-tag-chips)').hide();
            }
            $c.find('#stff-tags-wrapper').show();
        }

        function resetAndLoad($c, s) {
            s.currentPage = 1;
            $c.find('.stff-grid').html('');
            loadProjects($c, s);
        }

        function loadProjects($c, s, append = false) {
            const limitSetting = $c.data('limit');

            $.ajax({
                url: stff_data.ajax_url,
                type: 'POST',
                data: {
                    action: 'stff_filter_action',
                    nonce: stff_data.nonce,
                    section: s.section,
                    parent: s.currentParent,
                    chips: s.activeCategories,
                    tags: s.activeTags,
                    search: s.currentSearch,
                    page: s.currentPage
                },
                beforeSend: function () {
                    $loader.text(stff_data.strings.loading).show();
                    $loadMoreContainer.hide();
                    $noResults.hide();
                    if (!append) $grid.css('opacity', '0.5');
                },
                success: function (res) {
                    $loader.hide();
                    $grid.css('opacity', '1');
                    if (res.success) {
                        if (append) $grid.append(res.data.html);
                        else $grid.html(res.data.html);

                        if (limitSetting == 0 && s.currentPage < res.data.max) {
                            $loadMoreContainer.show();
                        }
                    } else {
                        if (!append) {
                            $grid.html('');
                            $noResults.text(stff_data.strings.no_results).fadeIn();
                        }
                    }
                }
            });
        }
    }
});
