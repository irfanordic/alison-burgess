"use client";

import Image from "next/image";
import type { PointerEvent } from "react";

const sculpture = "/marketing/lady-justice.webp";

export function HeroArtwork() {
  function moveReveal(event: PointerEvent<HTMLDivElement>) {
    if (event.pointerType !== "mouse") return;

    const { offsetX, offsetY } = event.nativeEvent;
    event.currentTarget.style.setProperty("--reveal-x", `${offsetX}px`);
    event.currentTarget.style.setProperty("--reveal-y", `${offsetY}px`);
  }

  return (
    <div
      aria-hidden="true"
      className="marketing-hero-artwork pointer-events-auto relative h-full w-full max-w-[48rem] sm:aspect-[1207/1303] sm:w-auto lg:max-w-[60%]"
      onPointerMove={moveReveal}
    >
      <Image
        src={sculpture}
        alt=""
        fill
        unoptimized
        loading="eager"
        fetchPriority="high"
        draggable={false}
        className="pointer-events-none select-none object-contain"
      />
      <div className="marketing-hero-reveal">
        <div className="marketing-hero-iridescence" style={{ maskImage: `url(${sculpture})` }} />
      </div>
    </div>
  );
}
