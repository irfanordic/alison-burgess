"use client";

import { useEffect, useRef, type FocusEvent, type ReactNode } from "react";

const revealThreshold = 0.15;

export function FooterReveal({ children }: { children: ReactNode }) {
  const footerRef = useRef<HTMLElement>(null);
  const panelRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const footer = footerRef.current;
    const panel = panelRef.current;
    if (!footer || !panel || !window.ResizeObserver || !window.IntersectionObserver) return;

    const viewport = window.visualViewport;
    const measure = () => {
      const panelHeight = Math.ceil(panel.getBoundingClientRect().height);
      const fits = panelHeight <= (viewport?.height ?? window.innerHeight);
      footer.style.setProperty("--footer-panel-height", `${panelHeight}px`);
      footer.toggleAttribute("data-pinned", fits);
    };

    const sizeObserver = new ResizeObserver(measure);
    sizeObserver.observe(panel);
    window.addEventListener("resize", measure);
    viewport?.addEventListener("resize", measure);
    measure();

    const visibilityObserver = new IntersectionObserver(([entry]) => {
      footer.toggleAttribute("data-visible", entry.isIntersecting);
      const readyToReveal = !footer.hasAttribute("data-pinned") || entry.intersectionRatio >= revealThreshold;
      if (entry.isIntersecting && readyToReveal) footer.setAttribute("data-entered", "");
    }, { threshold: [0, revealThreshold] });
    visibilityObserver.observe(footer);
    footer.setAttribute("data-motion-ready", "");

    return () => {
      sizeObserver.disconnect();
      visibilityObserver.disconnect();
      window.removeEventListener("resize", measure);
      viewport?.removeEventListener("resize", measure);
      footer.removeAttribute("data-motion-ready");
      footer.removeAttribute("data-pinned");
      footer.removeAttribute("data-visible");
      footer.style.removeProperty("--footer-panel-height");
    };
  }, []);

  function revealFocusedLink(event: FocusEvent<HTMLElement>) {
    const footer = event.currentTarget;
    if (!footer.hasAttribute("data-entered")) {
      footer.setAttribute("data-skip-entrance", "");
      footer.setAttribute("data-entered", "");
    }

    const panel = panelRef.current;
    if (
      panel &&
      getComputedStyle(panel).position === "fixed" &&
      event.target.getBoundingClientRect().top < footer.getBoundingClientRect().top
    ) {
      footer.scrollIntoView({ block: "end", behavior: "instant" });
    }
  }

  return (
    <footer ref={footerRef} className="site-footer" onFocusCapture={revealFocusedLink}>
      <div ref={panelRef} className="footer-panel">
        {children}
      </div>
    </footer>
  );
}
