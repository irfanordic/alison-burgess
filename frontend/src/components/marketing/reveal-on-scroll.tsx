"use client";

import { useEffect, useRef, type ReactNode } from "react";

export function RevealOnScroll({
  children,
  className,
  selector,
  enterClass,
}: {
  children: ReactNode;
  className: string;
  selector: string;
  enterClass: string;
}) {
  const container = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!container.current || !("IntersectionObserver" in window)) return;

    const observer = new IntersectionObserver((entries) => {
      for (const { target, isIntersecting } of entries) {
        if (isIntersecting) {
          target.classList.add(enterClass);
          observer.unobserve(target);
        }
      }
    });

    container.current.querySelectorAll(selector).forEach((item) => observer.observe(item));
    return () => observer.disconnect();
  }, [selector, enterClass]);

  return <div ref={container} className={className}>{children}</div>;
}
