"use client";

import { HighlightButton } from "@/components/ui/highlight-button";

export default function Default() {
  return (
    <div className="flex min-h-screen w-full flex-wrap items-center justify-center gap-6 bg-background p-12">
      <HighlightButton>Hover Me</HighlightButton>
      <HighlightButton
        highlightColor="rgba(59, 130, 246, 0.65)"
        borderColor="rgba(59, 130, 246, 0.8)"
      >
        Blue Glow
      </HighlightButton>
      <HighlightButton
        highlightColor="rgba(168, 85, 247, 0.65)"
        borderColor="rgba(168, 85, 247, 0.8)"
      >
        Purple Glow
      </HighlightButton>
      <HighlightButton
        highlightColor="rgba(34, 197, 94, 0.65)"
        borderColor="rgba(34, 197, 94, 0.8)"
      >
        Green Glow
      </HighlightButton>
    </div>
  );
}
