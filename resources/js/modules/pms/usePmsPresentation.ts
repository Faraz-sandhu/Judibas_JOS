import {onMounted, onBeforeUnmount} from 'vue';

/** Enter effects only; never wrap, reorder or replace interactive DOM nodes. */
export function usePmsPresentation() {
  let observer: MutationObserver | undefined;
  let frame = 0;
  const seen = new WeakSet<HTMLElement>();
  const pending = new Set<HTMLElement>();
  const active = new Set<Animation>();
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const selector = '.pd2-focus,.pd2-metric,.pd2-panel,.pd2-people-strip,.dashboard-heading,.pms-dashboard-stat,.dashboard-chart-card,.dashboard-deadline-card,.pms-table-card,.pms-project-card,.filter-card';
  function flush() {
    frame = 0;
    let index = 0;
    for (const element of pending) {
      if (seen.has(element) || !element.isConnected) continue;
      seen.add(element);
      if (reduced.matches || !element.getClientRects().length || index >= 10) continue;
      // A parent and its contents should not animate simultaneously.
      if (element.parentElement?.closest(selector)) continue;
      const animation = element.animate(
        [{opacity: .3, transform: 'translateY(9px)'}, {opacity: 1, transform: 'translateY(0)'}],
        {duration: 260, delay: Math.min(index++ * 25, 125), easing: 'cubic-bezier(.2,.75,.25,1)'},
      );
      active.add(animation);
      animation.finished.catch(() => {}).finally(() => active.delete(animation));
    }
    pending.clear();
  }
  function collect(node: HTMLElement) {
    if (node.matches(selector)) pending.add(node);
    node.querySelectorAll<HTMLElement>(selector).forEach(element => pending.add(element));
    if (!frame) frame = requestAnimationFrame(flush);
  }
  function stopMotion() { if (reduced.matches) active.forEach(animation => animation.cancel()); }
  onMounted(() => {
    const root = document.querySelector<HTMLElement>('.pms-experience');
    if (!root) return;
    collect(root);
    observer = new MutationObserver(records => {
      records.forEach(record => record.addedNodes.forEach(node => {
        if (node instanceof HTMLElement) collect(node);
      }));
    });
    observer.observe(root, {childList: true, subtree: true});
    reduced.addEventListener('change', stopMotion);
  });
  onBeforeUnmount(() => {
    observer?.disconnect();
    cancelAnimationFrame(frame);
    active.forEach(animation => animation.cancel());
    active.clear(); pending.clear();
    reduced.removeEventListener('change', stopMotion);
  });
}
