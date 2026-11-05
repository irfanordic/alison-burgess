"use client";

import type { ComponentProps } from "react";

/**
 * A <select> inside a GET filter form that applies itself as soon as it changes.
 * Without JavaScript it's an ordinary select and the form's button still works.
 */
export function AutoSubmitSelect(props: ComponentProps<"select">) {
  return <select {...props} onChange={(event) => event.currentTarget.form?.requestSubmit()} />;
}
