export function initCouponBonusDrawer(root = document) {
    const shell = root.querySelector('[data-coupon-mobile-shell]');
    const toggle = shell?.querySelector('[data-coupon-toggle]');
    const drawer = shell?.querySelector('[data-coupon-drawer]');

    if (!shell || !toggle || !drawer || shell.dataset.couponBound === 'true') return;

    shell.dataset.couponBound = 'true';

    const slideUpButton = shell.querySelector('[data-coupon-slide-up]');
    const swipeUpHint = shell.querySelector('[data-coupon-swipe-up]');
    const topbar = document.querySelector('.topbar');
    let isOpen = false;
    let dragStartY = null;
    let suppressClick = false;
    let screenSwipeStart = null;
    let suppressScreenClick = false;
    let lastScrollY = window.scrollY;

    const syncDrawerPosition = () => {
        const headerBottom = topbar?.getBoundingClientRect().bottom;
        const maxTop = Math.max(0, window.innerHeight - 52);
        const top = Number.isFinite(headerBottom) ? Math.max(0, Math.min(headerBottom, maxTop)) : 68;
        drawer.style.setProperty('--coupon-drawer-top', `${top}px`);
    };

    const setHidden = (hidden) => {
        const shouldHide = hidden && !isOpen;
        if (shouldHide && shell.contains(document.activeElement)) {
            document.activeElement.blur?.();
        }
        shell.inert = shouldHide;
        shell.classList.toggle('is-hidden', shouldHide);
        shell.setAttribute('aria-hidden', String(shouldHide));
        toggle.tabIndex = shouldHide ? -1 : 0;
    };

    const setOpen = (open) => {
        if (open) syncDrawerPosition();
        if (!open && drawer.contains(document.activeElement)) toggle.focus();
        isOpen = open;
        shell.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? toggle.dataset.closeLabel : toggle.dataset.openLabel);
        drawer.classList.toggle('is-open', open);
        drawer.setAttribute('aria-hidden', String(!open));
        drawer.inert = !open;
        document.body.classList.toggle('coupon-drawer-open', open);
        if (slideUpButton) {
            slideUpButton.setAttribute('aria-hidden', String(!open));
            slideUpButton.tabIndex = open ? 0 : -1;
            slideUpButton.inert = !open;
        }

        if (open) setHidden(false);
    };

    const suppressNextClick = () => {
        suppressClick = true;
        window.setTimeout(() => {
            suppressClick = false;
        }, 450);
    };

    const handleSwipe = (endY) => {
        if (dragStartY === null || typeof endY !== 'number') return;

        const distance = endY - dragStartY;
        dragStartY = null;
        if (Math.abs(distance) <= 50) return;

        suppressNextClick();
        if (distance > 0) setOpen(true);
        else if (isOpen) setOpen(false);
    };

    toggle.addEventListener('click', () => {
        if (suppressClick) {
            suppressClick = false;
            return;
        }
        setOpen(!isOpen);
    });

    toggle.addEventListener('pointerdown', (event) => {
        if (event.pointerType !== 'mouse' || event.button !== 0) return;
        dragStartY = event.clientY;
    });
    toggle.addEventListener('pointerup', (event) => {
        if (event.pointerType === 'mouse') handleSwipe(event.clientY);
    });
    toggle.addEventListener('pointercancel', () => {
        dragStartY = null;
    });

    toggle.addEventListener('touchstart', (event) => {
        dragStartY = event.touches[0]?.clientY ?? null;
    }, { passive: true });
    toggle.addEventListener('touchend', (event) => {
        handleSwipe(event.changedTouches[0]?.clientY);
    }, { passive: true });
    toggle.addEventListener('touchcancel', () => {
        dragStartY = null;
    }, { passive: true });

    const bindSwipeToClose = (element, { closeOnClick = true, trackSwipe = true } = {}) => {
        if (!element) return;
        let startY = null;

        const closeDrawer = () => {
            setOpen(false);
            toggle.focus();
        };

        if (closeOnClick) element.addEventListener('click', closeDrawer);
        if (!trackSwipe) return;

        const finishSwipe = (distance) => {
            if (isOpen && distance < -50) {
                suppressNextClick();
                closeDrawer();
            }
        };

        element.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'mouse' && event.button === 0) startY = event.clientY;
        });
        element.addEventListener('pointerup', (event) => {
            if (event.pointerType !== 'mouse' || startY === null) return;
            const distance = event.clientY - startY;
            startY = null;
            finishSwipe(distance);
        });
        element.addEventListener('pointercancel', () => {
            startY = null;
        });
        element.addEventListener('touchstart', (event) => {
            startY = event.touches[0]?.clientY ?? null;
        }, { passive: true });
        element.addEventListener('touchend', (event) => {
            if (startY === null) return;
            const distance = (event.changedTouches[0]?.clientY ?? startY) - startY;
            startY = null;
            finishSwipe(distance);
        }, { passive: true });
        element.addEventListener('touchcancel', () => {
            startY = null;
        }, { passive: true });
    };

    bindSwipeToClose(slideUpButton);
    bindSwipeToClose(swipeUpHint, { trackSwipe: false });
    bindSwipeToClose(drawer, { closeOnClick: false });

    drawer.addEventListener('click', (event) => {
        if (!suppressClick) return;
        suppressClick = false;
        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen) {
            setOpen(false);
            toggle.focus();
        }
    });

    document.addEventListener('click', (event) => {
        if (isOpen && event.target instanceof Node && !shell.contains(event.target)) {
            setOpen(false);
        }
    });

    document.addEventListener('touchstart', (event) => {
        screenSwipeStart = isOpen
            ? { x: event.touches[0]?.clientX ?? 0, y: event.touches[0]?.clientY ?? 0 }
            : null;
    }, { passive: true });
    document.addEventListener('touchend', (event) => {
        if (!isOpen || !screenSwipeStart) {
            screenSwipeStart = null;
            return;
        }

        const end = event.changedTouches[0];
        const deltaX = (end?.clientX ?? screenSwipeStart.x) - screenSwipeStart.x;
        const deltaY = (end?.clientY ?? screenSwipeStart.y) - screenSwipeStart.y;
        screenSwipeStart = null;

        if (deltaY < -50 && Math.abs(deltaY) > Math.abs(deltaX) * 1.2) {
            suppressScreenClick = true;
            window.setTimeout(() => {
                suppressScreenClick = false;
            }, 450);
            setOpen(false);
            toggle.focus();
        }
    }, { passive: true });
    document.addEventListener('touchcancel', () => {
        screenSwipeStart = null;
    }, { passive: true });
    document.addEventListener('click', (event) => {
        if (!suppressScreenClick) return;
        suppressScreenClick = false;
        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);

    window.addEventListener('scroll', () => {
        syncDrawerPosition();
        const currentY = window.scrollY;
        if (currentY <= 0) {
            lastScrollY = currentY;
            setHidden(false);
            return;
        }

        const delta = currentY - lastScrollY;
        if (Math.abs(delta) < 8) return;
        lastScrollY = currentY;

        if (isOpen) {
            setHidden(false);
            return;
        }

        setHidden(delta > 0);
    }, { passive: true });
    window.addEventListener('resize', syncDrawerPosition, { passive: true });

    setOpen(false);
    syncDrawerPosition();
    setHidden(window.scrollY > 0);
}
