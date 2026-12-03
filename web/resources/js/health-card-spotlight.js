const initializeHealthCardSpotlights = (root) => {
    root.querySelectorAll('[data-border-spotlight]').forEach((grid) => {
        if (!(grid instanceof HTMLElement) || grid.dataset.spotlightInitialized === 'true') return;

        const cards = [...grid.children].filter((card) => card instanceof HTMLElement);
        if (!cards.length) return;

        const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
        const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');
        if (!finePointer.matches || motionPreference.matches) return;

        grid.dataset.spotlightInitialized = 'true';
        let pointer = null;
        let animationFrame = 0;

        const updateSpotlight = () => {
            animationFrame = 0;
            if (!pointer) return;

            const gridRect = grid.getBoundingClientRect();
            const maxDistance = Math.max(1, Math.hypot(gridRect.width, gridRect.height) * 0.72);
            const intensity = Number.parseFloat(grid.dataset.spotlightIntensity || '1');
            const positions = cards.map((card) => {
                const rect = card.getBoundingClientRect();
                const centerX = rect.left + rect.width / 2;
                const centerY = rect.top + rect.height / 2;
                const distance = Math.hypot(pointer.x - centerX, pointer.y - centerY);
                const strength = Math.max(0, 1 - distance / maxDistance) * intensity;

                return {
                    card,
                    x: pointer.x - rect.left,
                    y: pointer.y - rect.top,
                    strength,
                };
            });

            positions.forEach(({ card, x, y, strength }) => {
                card.style.setProperty('--x', `${x}px`);
                card.style.setProperty('--y', `${y}px`);
                card.style.setProperty('--spotlight-strength', strength.toFixed(3));
            });
        };

        grid.addEventListener('pointermove', (event) => {
            if (event.pointerType === 'touch' || event.pointerType === 'pen') return;
            pointer = { x: event.clientX, y: event.clientY };
            if (!animationFrame) animationFrame = window.requestAnimationFrame(updateSpotlight);
        }, { passive: true });

        grid.addEventListener('pointerleave', () => {
            pointer = null;
            if (animationFrame) {
                window.cancelAnimationFrame(animationFrame);
                animationFrame = 0;
            }
            cards.forEach((card) => card.style.setProperty('--spotlight-strength', '0'));
        }, { passive: true });
    });
};

initializeHealthCardSpotlights(document);
