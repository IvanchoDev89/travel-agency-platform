(function($) {
    'use strict';

    var header = $('#site-header');
    var mobileToggle = $('#mobile-toggle');
    var headerCenter = $('.header-center');
    var navMenu = headerCenter.find('.nav-menu').first();
    var moreMenu = $('#nav-more-menu');
    var moreDropdown = $('#nav-more-dropdown');
    var moreToggle = $('.nav-more-toggle');
    var mobileOverlay = $('#mobile-overlay');
    var searchToggle = $('#nav-search-toggle');
    var searchOverlay = $('#nav-search-overlay');
    var searchInput = $('#nav-search-input');
    var searchClose = $('#nav-search-close');
    var userBtn = $('#nav-user-btn');
    var userDropdown = $('#nav-user-dropdown');
    var isTouch = 'ontouchstart' in window;
    var BREAKPOINT = 769;
    var REDUCED = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (isTouch) {
        header.attr('data-touch', 'true');
    }

    mobileToggle.attr('aria-controls', 'main-nav');

    /* ===== Collapsible sections: open on desktop ---------- */
    if (window.innerWidth > 768) {
        document.querySelectorAll('details.tap-collapse').forEach(function(d) {
            d.setAttribute('open', '');
        });
    }

    /* ===== Mobile menu ===== */
    function closeMobileMenu() {
        headerCenter.removeClass('open').removeAttr('role').removeAttr('aria-modal');
        mobileToggle.removeClass('active').attr('aria-expanded', 'false');
        mobileOverlay.removeClass('open').attr('aria-hidden', 'true');
        $('body').removeClass('tap-menu-open').css('overflow', '');
        closeUserDropdown();
        mobileToggle.trigger('focus');
    }

    function openMobileMenu() {
        headerCenter.addClass('open').attr({ 'role': 'dialog', 'aria-modal': 'true' });
        mobileToggle.addClass('active').attr('aria-expanded', 'true');
        mobileOverlay.addClass('open').attr('aria-hidden', 'false');
        $('body').addClass('tap-menu-open').css('overflow', 'hidden');
        var first = headerCenter.find('.mobile-drawer-search input, .nav-menu a:visible, .submenu-toggle:visible').first();
        if (first.length) first.trigger('focus');
    }

    mobileToggle.on('click', function(e) {
        e.stopPropagation();
        headerCenter.hasClass('open') ? closeMobileMenu() : openMobileMenu();
    });

    var mobileCloseBtn = $('#mobile-close-btn');
    if (mobileCloseBtn.length) {
        mobileCloseBtn.on('click', closeMobileMenu);
    }
    mobileOverlay.on('click', closeMobileMenu);

    /* ===== Focus trap inside drawer ===== */
    headerCenter.on('keydown', function(e) {
        if (!headerCenter.hasClass('open')) return;
        if (e.key !== 'Tab') return;
        var focusable = headerCenter.find('a:visible, button:visible, input:visible, select:visible, textarea:visible, [tabindex]:not([tabindex="-1"]):visible');
        if (!focusable.length) return;
        var first = focusable.first();
        var last = focusable.last();
        if (e.shiftKey) {
            if (document.activeElement === first[0]) {
                e.preventDefault();
                last.focus();
            }
        } else {
            if (document.activeElement === last[0]) {
                e.preventDefault();
                first.focus();
            }
        }
    });

    /* ===== Close drawer when navigating ===== */
    headerCenter.on('click', '.nav-menu a.nav-link, .mobile-drawer-brand a', function() {
        if ($(window).width() >= BREAKPOINT) return;
        var href = $(this).attr('href');
        if (!href || href === '#') return;
        closeMobileMenu();
    });

    /* ===== Submenu accordion (mobile) ===== */
    headerCenter.on('click', '.submenu-toggle', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var $btn = $(this);
        var $parent = $btn.closest('.menu-item-has-children');
        var $submenu = $parent.find('> .sub-menu');

        $btn.toggleClass('active');
        $submenu.stop(true, true).slideToggle(250);
    });

    /* ===== Desktop click-to-toggle submenus (touch fallback) ===== */
    headerCenter.on('click', '.nav-menu > .menu-item-has-children > a.nav-link', function(e) {
        if ($(window).width() < BREAKPOINT) return;
        var $link = $(this);
        var $parent = $link.parent();
        var $submenu = $parent.find('> .sub-menu');

        if (!$submenu.length) return;

        if (isTouch) {
            var expanded = $link.attr('aria-expanded') === 'true';
            if (!expanded) {
                e.preventDefault();
                $('.nav-menu > li > a.nav-link').attr('aria-expanded', 'false');
                $('.nav-menu > .menu-item-has-children > .sub-menu').removeClass('open');
                $link.attr('aria-expanded', 'true');
                $submenu.addClass('open');
            }
            return;
        }

        if ($(window).width() >= BREAKPOINT) return;
    });

    /* ===== Keyboard nav ===== */
    $(document).on('keyup', function(e) {
        if (e.key === 'Escape') {
            if (headerCenter.hasClass('open')) closeMobileMenu();
            if (searchOverlay.hasClass('open')) closeSearch();
            if (userDropdown.hasClass('open')) {
                closeUserDropdown();
                userBtn.trigger('focus');
            }
            if (moreDropdown.hasClass('open')) {
                moreToggle.attr('aria-expanded', 'false');
                moreDropdown.removeClass('open');
                moreToggle.trigger('focus');
            }
        }
    });

    /* ===== User dropdown =====
       Never steal focus on outside-click: closeUserDropdown() must not call
       userBtn.trigger('focus') on mouse interaction, otherwise every click on
       the page (inputs, textareas, selects) loses focus to the nav button and
       the user cannot type. Focus is only restored on Escape (keyboard use). */
    function closeUserDropdown() {
        userDropdown.removeClass('open');
        userBtn.attr('aria-expanded', 'false');
    }

    userBtn.on('click', function(e) {
        e.stopPropagation();
        var isOpen = userDropdown.hasClass('open');
        userDropdown.toggleClass('open');
        userBtn.attr('aria-expanded', userDropdown.hasClass('open'));
        if (!isOpen) {
            userDropdown.attr('role', 'menu');
            if ($(window).width() < BREAKPOINT) {
                // The drawer is scrollable: bring the account links into view
                // instead of opening them below the fold.
                setTimeout(function() {
                    if (userDropdown.length) {
                        userDropdown[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                    }
                }, 60);
            } else {
                var first = userDropdown.find('a, button').first();
                if (first.length) setTimeout(function() { first.trigger('focus'); }, 50);
            }
        }
    });

    $(document).on('click', function(e) {
        if (userDropdown.hasClass('open') && !$(e.target).closest('.nav-user-dropdown-wrapper').length) {
            closeUserDropdown();
        }
    });

    /* ===== Search ===== */
    function closeSearch() {
        searchOverlay.removeClass('open').removeAttr('role').removeAttr('aria-modal');
        searchInput.val('');
        searchToggle.trigger('focus');
    }

    searchToggle.on('click', function() {
        if ($(window).width() < BREAKPOINT) return;
        searchOverlay.addClass('open').attr({'role': 'dialog', 'aria-modal': 'true', 'aria-label': (window.tapI18n && window.tapI18n.searchAria) || 'Buscar'});
        setTimeout(function() { searchInput.trigger('focus'); }, 120);
    });

    searchClose.on('click', closeSearch);

    $(document).on('click', function(e) {
        if (!$(e.target).closest('#nav-search-toggle, #nav-search-overlay').length) {
            if (searchOverlay.hasClass('open')) closeSearch();
        }
    });

    /* ===== Scroll effects ===== */
    var lastScroll = 0;
    var scrollTicking = false;
    $(window).on('scroll', function() {
        if (!scrollTicking) {
            window.requestAnimationFrame(function() {
                var st = $(window).scrollTop();
                if (st > 20) {
                    header.addClass('scrolled');
                } else {
                    header.removeClass('scrolled');
                }
                lastScroll = st;
                scrollTicking = false;
            });
            scrollTicking = true;
        }
    });

    /* ===== Overflow detection: move items to "More" ===== */
    function manageOverflow() {
        var w = $(window).width();
        if (w < BREAKPOINT) {
            moreMenu.attr('hidden', '');
            moveAllBack();
            return;
        }

        var container = header.find('.header-inner');
        var avail = container.width();
        var used = 0;

        /* Brand */
        var brand = container.find('.site-branding');
        used += brand.outerWidth(true) || 0;

        /* Center area: we calc space for nav + actions */
        var center = container.find('.header-center');
        var centerW = center.outerWidth(true) || 0;
        var actionsW = center.find('.nav-actions').outerWidth(true) || 0;
        var moreW = moreMenu.outerWidth(true) || 0;
        var padding = 32;

        var navAvail = avail - used - actionsW - moreW - padding;
        var navContainer = center.find('.main-navigation .nav-menu').first();
        var items = navContainer.children('li').not('#nav-more-menu');
        var totalItemsW = 0;
        var visibleCount = 0;

        items.each(function() {
            totalItemsW += $(this).outerWidth(true) || 0;
        });

        if (totalItemsW <= navAvail) {
            moreMenu.attr('hidden', '');
            moveAllBack();
            return;
        }

        moreMenu.removeAttr('hidden');
        moreDropdown.empty();
        var runningW = 0;

        items.each(function() {
            var itemW = $(this).outerWidth(true) || 0;
            if (runningW + itemW <= navAvail) {
                runningW += itemW;
                visibleCount++;
            } else {
                var clone = $(this).clone(true, true);
                clone.find('.sub-menu').removeClass('open').css('display', '');
                moreDropdown.append(clone);
                $(this).detach();
            }
        });

        if (!moreDropdown.children().length) {
            moreMenu.attr('hidden', '');
        }
    }

    function moveAllBack() {
        if (!moreDropdown.children().length) return;
        var navContainer = headerCenter.find('.main-navigation .nav-menu').first();
        moreDropdown.children().each(function() {
            $(this).insertBefore(moreMenu);
        });
    }

    /* ===== More menu toggle on desktop ===== */
    moreToggle.on('click', function(e) {
        e.preventDefault();
        if ($(window).width() < BREAKPOINT) return;
        var expanded = $(this).attr('aria-expanded') === 'true';
        $(this).attr('aria-expanded', expanded ? 'false' : 'true');
        moreDropdown.toggleClass('open');
    });

    /* Close more dropdown on click outside */
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.nav-more-toggle-wrapper').length) {
            moreToggle.attr('aria-expanded', 'false');
            moreDropdown.removeClass('open');
        }
    });

    /* ===== Animations ===== */
    if (REDUCED) {
        $('.tap-categories-grid .tap-category-card, .tap-section').css({ opacity: 1, transform: 'translateY(0)' });
    } else {
        $('.tap-categories-grid .tap-category-card').each(function(i) {
            $(this).css({ opacity: 0, transform: 'translateY(20px)' });
            setTimeout(function() {
                $(this).css({ transition: 'all 0.5s ease', opacity: 1, transform: 'translateY(0)' });
            }.bind(this), i * 100);
        });

        if (window.IntersectionObserver) {
            var observer = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    if (entry.isIntersecting) {
                        $(entry.target).css({ opacity: 1, transform: 'translateY(0)' });
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.1 });

            $('.tap-section').each(function() {
                $(this).css({ opacity: 0, transform: 'translateY(30px)', transition: 'all 0.7s ease' });
                observer.observe(this);
            });
        } else {
            $('.tap-section').css({ opacity: 1, transform: 'translateY(0)' });
        }
    }

    var hero = $('.tap-hero').not('.tap-landing-hero');
    if (hero.length) {
        var heroBg = hero.find('.tap-hero-bg');
        var heroTicking = false;
        if (heroBg.length && !REDUCED) {
            $(window).on('scroll', function() {
                if (heroTicking) return;
                heroTicking = true;
                window.requestAnimationFrame(function() {
                    var scroll = window.scrollY || $(window).scrollTop();
                    heroBg.css('transform', 'translateY(' + (scroll * 0.3) + 'px)');
                    heroTicking = false;
                });
            });
        }
    }

    /* ===== Landing stat counters ===== */
    var statNums = $('.tap-landing-stat-num[data-count]');
    if (statNums.length && !REDUCED) {
        var runCount = function(el) {
            var $el = $(el);
            var target = parseInt($el.attr('data-count'), 10);
            if (isNaN(target) || target < 0) return;
            var start = null;
            var DURATION = 1200;
            var step = function(ts) {
                if (start === null) start = ts;
                var p = Math.min((ts - start) / DURATION, 1);
                var eased = 1 - Math.pow(1 - p, 3);
                $el.text(Math.round(target * eased).toLocaleString());
                if (p < 1) {
                    window.requestAnimationFrame(step);
                } else {
                    $el.removeAttr('data-count');
                }
            };
            $el.text('0');
            window.requestAnimationFrame(step);
        };
        if (window.IntersectionObserver) {
            var countObserver = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    if (entry.isIntersecting) {
                        runCount(entry.target);
                        countObserver.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.6 });
            statNums.each(function() {
                countObserver.observe(this);
            });
        } else {
            statNums.each(function() {
                runCount(this);
            });
        }
    }

    /* ===== Hash scroll ===== */
    var hash = window.location.hash;
    if (hash) {
        setTimeout(function() {
            var target = $(hash);
            if (target.length) {
                $('html, body').animate({ scrollTop: target.offset().top - 90 }, 500);
            }
        }, 300);
    }

    /* ===== Resize handler ===== */
    var resizeTimer;
    $(window).on('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function() {
            var w = $(window).width();
            if (w >= BREAKPOINT) {
                if (headerCenter.hasClass('open')) closeMobileMenu();
                manageOverflow();
            } else {
                closeUserDropdown();
                if (!moreMenu.attr('hidden')) {
                    moreMenu.attr('hidden', '');
                    moveAllBack();
                }
            }
        }, 200);
    });

    /* ===== Touch swipe to close menu ===== */
    if (isTouch) {
        var touchStartX = 0;
        var touchStartY = 0;
        var swiping = false;

        document.addEventListener('touchstart', function(e) {
            if (!e.touches || !e.touches[0]) return;
            var touch = e.touches[0];
            touchStartX = touch.clientX;
            touchStartY = touch.clientY;
            swiping = false;
        }, { passive: true });

        document.addEventListener('touchmove', function(e) {
            if (swiping || !headerCenter.hasClass('open')) return;
            if (!e.touches || !e.touches[0]) return;
            var touch = e.touches[0];
            var diffX = touch.clientX - touchStartX;
            var diffY = Math.abs(touch.clientY - touchStartY);

            if (diffY > 20) { swiping = true; return; }

            if (diffX > 60) {
                swiping = true;
                closeMobileMenu();
            }
        }, { passive: true });
    }

    // ===== Theme toggle (light/dark) =====
    var themeToggle = document.getElementById('nav-theme-toggle');
    function syncThemeToggle() {
        if (!themeToggle) return;
        var isDark = document.documentElement.classList.contains('dark');
        themeToggle.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        var label = isDark
            ? (themeToggle.getAttribute('data-label-light') || '')
            : (themeToggle.getAttribute('data-label-dark') || '');
        if (label) {
            themeToggle.setAttribute('aria-label', label);
            themeToggle.setAttribute('title', label);
        }
    }
    function applyTheme(mode) {
        if (mode === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
        syncThemeToggle();
        try { localStorage.setItem('tap-theme', mode); } catch (e) {}
    }
    // Initial theme: respect stored preference, else system preference.
    (function() {
        var stored = null;
        try { stored = localStorage.getItem('tap-theme'); } catch (e) {}
        if (stored === 'dark' || stored === 'light') {
            applyTheme(stored);
        } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.documentElement.classList.add('dark');
        }
    })();
    if (themeToggle) {
        syncThemeToggle();
        themeToggle.addEventListener('click', function() {
            var isDark = document.documentElement.classList.contains('dark');
            applyTheme(isDark ? 'light' : 'dark');
        });
    }

    manageOverflow();

})(jQuery);


/* Scroll-to-top button (moved out of an inline footer script). */
(function() {
    var btn = document.getElementById('tap-scroll-top');
    if (!btn) return;
    function toggle() {
        if (window.scrollY > 300) btn.classList.add('is-visible');
        else btn.classList.remove('is-visible');
    }
    window.addEventListener('scroll', toggle, { passive: true });
    toggle();
    btn.addEventListener('click', function() {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
})();

/* Unregister legacy service workers (PWA removed; moved out of header inline script). */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function() {
        navigator.serviceWorker.getRegistrations().then(function(regs) {
            return Promise.all(regs.map(function(r) { return r.unregister(); }));
        }).catch(function() {});
    });
}

/* Landing page: hero video on demand + entrance animations (moved out of an
   inline <script> in front-page.php so CSP can be tightened). */
(function () {
    function boot() {
        // Load the hero video only when visible, never on mobile/reduced-motion/
        // Save-Data. The poster is already shown, so this is a pure improvement.
        (function () {
            var v = document.querySelector('.tap-landing-hero-video');
            if (!v || !v.dataset.src) return;
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            var small  = window.matchMedia && window.matchMedia('(max-width: 768px)').matches;
            var save   = navigator.connection && navigator.connection.saveData;
            if (reduce || small || save || !('IntersectionObserver' in window)) return;
            var heroObserver;
            var loadVideo = function () {
                if (v.src) return;
                v.src = v.dataset.src;
                var p = v.play();
                if (p && p.catch) p.catch(function () {});
                if (heroObserver) heroObserver.disconnect();
            };
            heroObserver = new IntersectionObserver(function (entries) {
                if (entries.some(function (e) { return e.isIntersecting; })) loadVideo();
            }, { threshold: 0.5 });
            heroObserver.observe(v);
            // Click-to-play fallback for users whose autoplay is blocked.
            v.addEventListener('click', loadVideo);
        })();

        if (!('IntersectionObserver' in window)) return;
        var els = document.querySelectorAll('.tap-section, .tap-landing-dest-card, .tap-landing-card, .tap-landing-article-card, .tap-landing-pillar-card, .tap-landing-review-card, .tap-landing-agency-card, .tap-stat-card');
        els.forEach(function (el) { el.classList.add('tap-landing-animate'); });
        var obs = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) {
                    en.target.classList.add('is-visible');
                    obs.unobserve(en.target);
                }
            });
        }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });
        els.forEach(function (el) { obs.observe(el); });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();

/* FAQ page: live filter over the question groups. */
(function () {
    var input = document.getElementById('tap-faq-search');
    if (!input) return;
    var items = Array.prototype.slice.call(document.querySelectorAll('[data-faq-group] .tap-faq-item'));
    var groups = Array.prototype.slice.call(document.querySelectorAll('[data-faq-group]'));
    var empty = document.querySelector('.tap-faq-empty');
    function apply() {
        var q = input.value.trim().toLowerCase();
        var shown = 0;
        items.forEach(function (item) {
            var match = !q || item.textContent.toLowerCase().indexOf(q) !== -1;
            item.hidden = !match;
            if (match) {
                shown++;
                item.open = !!q;
            }
        });
        groups.forEach(function (group) {
            group.hidden = group.querySelectorAll('.tap-faq-item:not([hidden])').length === 0;
        });
        if (empty) empty.hidden = shown !== 0;
    }
    input.addEventListener('input', apply);
})();

/* Blog hero: play the background video only on desktop, without reduced
   motion or Save-Data. home.php ships preload="none" + poster so mobile and
   data-saver visitors never download the MP4. */
(function () {
    function initBlogVideo() {
        var video = document.querySelector('.tap-blog-hero-video');
        if (!video) { return; }
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var small  = window.matchMedia && window.matchMedia('(max-width: 768px)').matches;
        var save   = navigator.connection && navigator.connection.saveData;
        if (reduce || small || save) { return; }
        var play = video.play();
        if (play && typeof play.catch === 'function') {
            play.catch(function () { /* Poster stays visible if autoplay is blocked. */ });
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBlogVideo);
    } else {
        initBlogVideo();
    }
})();
