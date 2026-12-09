import type { Directive } from 'vue';

/**
 * Animación de aparición al hacer scroll (fade + leve desplazamiento
 * hacia arriba). Dos formas de usarla:
 *
 * 1. Directiva, para elementos concretos:
 *      <section v-reveal>            → aparece al entrar en pantalla
 *      <div v-reveal="index * 80">   → con retraso (ms) para escalonar
 *
 * 2. Automática, para todo el contenido de una página pública:
 *      autoReveal()  → recorre las secciones de <main> y el footer y
 *                      anima sus bloques y tarjetas, de arriba hacia
 *                      abajo y escalonadas.
 *
 * - Sin JS el contenido se ve normal (los estilos se aplican al montar).
 * - Respeta "prefers-reduced-motion".
 * - Lo que ya está en pantalla aparece de inmediato (efecto de entrada).
 * - Al terminar limpia sus estilos para no interferir con hovers.
 */

type RevealElement = HTMLElement & { __revealCleanup?: () => void };

const MAX_DELAY_MS = 600;
const DISTANCE_PX = 28;
const DURATION_MS = 700;

let observer: IntersectionObserver | null = null;
const callbacks = new WeakMap<Element, () => void>();

const getObserver = (): IntersectionObserver => {
    if (!observer) {
        observer = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        callbacks.get(entry.target)?.();
                    }
                }
            },
            { rootMargin: '0px 0px -8% 0px', threshold: 0 },
        );
    }

    return observer;
};

const shouldAnimate = (): boolean =>
    typeof window !== 'undefined' &&
    'IntersectionObserver' in window &&
    !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Oculta el elemento y lo muestra con animación cuando entra al viewport.
 */
export const prepareReveal = (el: RevealElement, delayMs = 0): void => {
    if (!shouldAnimate() || el.dataset.reveal !== undefined) {
        return;
    }

    el.dataset.reveal = '';

    const delay = Math.min(Math.max(delayMs || 0, 0), MAX_DELAY_MS);

    el.style.opacity = '0';
    el.style.transform = `translate3d(0, ${DISTANCE_PX}px, 0)`;
    el.style.willChange = 'opacity, transform';

    const clear = () => {
        el.style.removeProperty('opacity');
        el.style.removeProperty('transform');
        el.style.removeProperty('transition');
        el.style.removeProperty('will-change');
    };

    const reveal = () => {
        getObserver().unobserve(el);
        callbacks.delete(el);

        el.style.transition = `opacity ${DURATION_MS}ms ease ${delay}ms, transform ${DURATION_MS}ms cubic-bezier(0.2, 0.7, 0.2, 1) ${delay}ms`;

        requestAnimationFrame(() => {
            el.style.opacity = '1';
            el.style.transform = 'translate3d(0, 0, 0)';
        });

        const onEnd = (event: TransitionEvent) => {
            if (event.target === el && event.propertyName === 'opacity') {
                el.removeEventListener('transitionend', onEnd);
                clear();
            }
        };

        el.addEventListener('transitionend', onEnd);

        // Por si transitionend no llega (pestaña en segundo plano, etc.).
        window.setTimeout(clear, DURATION_MS + delay + 200);
    };

    callbacks.set(el, reveal);
    getObserver().observe(el);

    el.__revealCleanup = () => {
        getObserver().unobserve(el);
        callbacks.delete(el);
    };
};

export const vReveal: Directive<RevealElement, number | undefined> = {
    mounted(el, binding) {
        prepareReveal(el, Number(binding.value) || 0);
    },

    beforeUnmount(el) {
        el.__revealCleanup?.();
    },
};

/*
|--------------------------------------------------------------------------
| Automático para páginas completas
|--------------------------------------------------------------------------
*/

const SKIP_TAGS = new Set(['SCRIPT', 'STYLE', 'TEMPLATE', 'LINK', 'META', 'BR', 'HR']);

/** Elementos que no conviene animar (decorativos, fijos, ya animados…). */
const isAnimatable = (el: HTMLElement): boolean => {
    if (SKIP_TAGS.has(el.tagName) || el.offsetHeight === 0) {
        return false;
    }

    if (el.closest('[data-reveal], [data-no-reveal]') || el.querySelector('[data-reveal]')) {
        return false;
    }

    const style = window.getComputedStyle(el);

    // Absolutos/fijos suelen ser decoración u overlays; con transform propio
    // (p. ej. centrados con translate) la animación los movería.
    return (
        !['absolute', 'fixed', 'sticky'].includes(style.position) &&
        style.transform === 'none' &&
        style.visibility !== 'hidden'
    );
};

const visibleChildren = (el: Element): HTMLElement[] =>
    Array.from(el.children).filter(
        (child): child is HTMLElement =>
            child instanceof HTMLElement && !SKIP_TAGS.has(child.tagName) && child.offsetHeight > 0,
    );

/** Desciende por envoltorios de un solo hijo hasta encontrar los bloques. */
const findBlocks = (el: Element, depth = 0): HTMLElement[] => {
    const children = visibleChildren(el).filter((child) => {
        const position = window.getComputedStyle(child).position;

        return position !== 'absolute' && position !== 'fixed';
    });

    if (children.length === 1 && depth < 4) {
        return findBlocks(children[0], depth + 1);
    }

    return children;
};

/** Cuadrículas o listas de tarjetas: se animan sus hijos escalonados. */
const isCollection = (el: HTMLElement): boolean => {
    const children = visibleChildren(el);

    if (children.length < 3) {
        return false;
    }

    const display = window.getComputedStyle(el).display;

    return (
        display.includes('grid') ||
        (display.includes('flex') && window.getComputedStyle(el).flexWrap === 'wrap') ||
        el.tagName === 'UL' ||
        el.tagName === 'OL'
    );
};

const revealSection = (section: Element): void => {
    let order = 0;

    for (const block of findBlocks(section)) {
        // Bloque que contiene una cuadrícula de tarjetas → animar tarjetas.
        const grid = isCollection(block)
            ? block
            : visibleChildren(block).find((child) => isCollection(child));

        if (grid && !grid.closest('[data-reveal]') && !grid.querySelector('[data-reveal]')) {
            if (grid !== block) {
                for (const child of visibleChildren(block)) {
                    if (child !== grid && isAnimatable(child)) {
                        prepareReveal(child, order++ * 90);
                    }
                }
            }

            visibleChildren(grid).forEach((card, index) => {
                if (isAnimatable(card)) {
                    prepareReveal(card, (index % 4) * 90);
                }
            });

            continue;
        }

        if (isAnimatable(block)) {
            prepareReveal(block, order++ * 90);
        }
    }
};

/**
 * Aplica la animación a todo el contenido de la página actual.
 * La primera sección (portada) no se toca. Es idempotente.
 */
export const autoReveal = (root: ParentNode = document): void => {
    if (!shouldAnimate()) {
        return;
    }

    const main = root.querySelector('main');

    if (main) {
        const sections = Array.from(main.querySelectorAll('section')).filter(
            (section) => !section.parentElement?.closest('section'),
        );

        sections.slice(1).forEach(revealSection);
    }

    root.querySelectorAll('footer').forEach((footer) => {
        if (!footer.closest('main')) {
            revealSection(footer);
        }
    });
};
