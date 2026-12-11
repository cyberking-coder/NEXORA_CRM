import type { Config } from "tailwindcss";
import plugin from "tailwindcss/plugin";

/**
 * Tailwind theme mapped 1:1 onto the CSS variables in app/globals.css (spec section 4).
 * The default palette, spacing and type scales are REPLACED (not extended) so that
 * off-token values cannot be used by accident.
 */
const v = (name: string) => `var(--${name})`;

/**
 * Component SIZES (width/height) use the usual 4px-based size scale; SPACING (padding,
 * margin, gap, inset) is restricted to the 4-pt tokens in 4.8 below.
 */
const sizeKeys = [0, 0.5, 1, 1.5, 2, 2.5, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 14, 16, 18, 20, 24, 28, 32, 36, 40, 44, 48, 52, 56, 60, 64, 72, 80, 96];
const sizes: Record<string, string> = Object.fromEntries(sizeKeys.map((k) => [String(k), `${k * 4}px`]));
sizes.px = "1px";
const fractions = { "1/2": "50%", "1/3": "33.333333%", "2/3": "66.666667%", "1/4": "25%", "3/4": "75%", "2/5": "40%", "3/5": "60%", "4/5": "80%", full: "100%" };

const config: Config = {
  content: ["./app/**/*.{ts,tsx}", "./components/**/*.{ts,tsx}", "./lib/**/*.{ts,tsx}"],
  theme: {
    screens: {
      // 4.13: mobile < 640 · tablet 640–1023 · laptop 1024–1279 · desktop ≥ 1280
      sm: "640px",
      lg: "1024px",
      xl: "1280px",
      "2xl": "1440px",
    },
    colors: {
      transparent: "transparent",
      current: "currentColor",
      inherit: "inherit",
      white: v("bg-surface"),
      app: v("bg-app"),
      surface: v("bg-surface"),
      subtle: v("bg-subtle"),
      border: v("border"),
      "border-strong": v("border-strong"),
      divider: v("divider"),
      "kanban-column": v("kanban-column"),
      overlay: v("overlay"),
      text: {
        primary: v("text-primary"),
        secondary: v("text-secondary"),
        placeholder: v("text-placeholder"),
        disabled: v("text-disabled"),
      },
      nav: {
        bg: v("nav-bg"),
        hover: v("nav-hover"),
        active: v("nav-active"),
        text: v("nav-text"),
        "text-active": v("nav-text-active"),
        label: v("nav-section-label"),
      },
      primary: {
        50: v("primary-50"),
        100: v("primary-100"),
        200: v("primary-200"),
        300: v("primary-300"),
        400: v("primary-400"),
        500: v("primary-500"),
        600: v("primary-600"),
        700: v("primary-700"),
        800: v("primary-800"),
      },
      success: { fg: v("success-fg"), bg: v("success-bg") },
      warning: { fg: v("warning-fg"), bg: v("warning-bg") },
      danger: { fg: v("danger-fg"), bg: v("danger-bg") },
      info: { fg: v("info-fg"), bg: v("info-bg") },
      neutral: { fg: v("neutral-fg"), bg: v("neutral-bg") },
      chart: {
        1: v("chart-1"),
        2: v("chart-2"),
        3: v("chart-3"),
        4: v("chart-4"),
        5: v("chart-5"),
        6: v("chart-6"),
      },
    },
    // 4.8: 4-pt scale only (plus 2px for hairline paddings and the 6px status dot,
    // and the fixed component sizes from 4.14).
    spacing: {
      0: "0px",
      px: "1px",
      0.5: "2px",
      1: "4px",
      1.5: "6px",
      2: "8px",
      3: "12px",
      4: "16px",
      5: "20px",
      6: "24px",
      7: "28px",
      8: "32px",
      9: "36px",
      10: "40px",
      11: "44px",
      12: "48px",
      14: "56px",
      16: "64px",
      18: "72px",
    },
    fontFamily: {
      sans: ['"Inter Variable"', "Inter", "system-ui", "-apple-system", '"Segoe UI"', '"Noto Sans Devanagari"', "sans-serif"],
    },
    // 4.7 type scale: [size, { lineHeight, fontWeight, letterSpacing }]
    fontSize: {
      display: ["30px", { lineHeight: "38px", fontWeight: "600" }],
      h1: ["24px", { lineHeight: "32px", fontWeight: "600", letterSpacing: "-0.01em" }],
      metric: ["18px", { lineHeight: "26px", fontWeight: "600" }],
      h2: ["16px", { lineHeight: "24px", fontWeight: "600" }],
      h3: ["14px", { lineHeight: "20px", fontWeight: "600" }],
      body: ["14px", { lineHeight: "20px" }],
      "body-sm": ["13px", { lineHeight: "18px" }],
      caption: ["12px", { lineHeight: "16px" }],
      kpi: ["28px", { lineHeight: "36px", fontWeight: "600" }],
    },
    fontWeight: {
      normal: "400",
      medium: "500",
      semibold: "600",
      bold: "700",
    },
    borderRadius: {
      none: "0px",
      sm: v("radius-sm"),
      md: v("radius-md"),
      lg: v("radius-lg"),
      full: v("radius-full"),
    },
    boxShadow: {
      none: "none",
      popover: v("shadow-popover"),
      modal: v("shadow-modal"),
      drag: v("shadow-drag"),
    },
    zIndex: {
      0: "0",
      10: "10",
      20: "20",
      sidebar: "30",
      topbar: "40",
      dropdown: "50",
      drawer: "60",
      modal: "70",
      toast: "80",
      tooltip: "90",
    },
    transitionDuration: {
      fast: v("motion-fast"),
      medium: v("motion-medium"),
      slow: v("motion-slow"),
    },
    width: { auto: "auto", ...sizes, ...fractions, screen: "100vw", min: "min-content", max: "max-content", fit: "fit-content" },
    minWidth: { 0: "0px", ...sizes, full: "100%", min: "min-content", max: "max-content", fit: "fit-content" },
    maxWidth: { none: "none", ...sizes, full: "100%", min: "min-content", max: "max-content", fit: "fit-content", xs: "320px", sm: "384px", screen: "100vw" },
    height: { auto: "auto", ...sizes, ...fractions, screen: "100vh", dvh: "100dvh", min: "min-content", max: "max-content", fit: "fit-content" },
    minHeight: { 0: "0px", ...sizes, full: "100%", screen: "100vh", dvh: "100dvh" },
    maxHeight: { none: "none", ...sizes, full: "100%", screen: "100vh", dvh: "100dvh" },
    size: { ...sizes, ...fractions, auto: "auto" },
    extend: {
      padding: {
        /** Clears the 64px mobile tab bar plus room for the floating action button. */
        tabbar: "calc(96px + env(safe-area-inset-bottom))",
      },
      inset: {
        /** Floating action button: 16px above the 64px mobile tab bar and the safe area. */
        fab: "calc(80px + env(safe-area-inset-bottom))",
      },
      width: {
        sidebar: v("sidebar-w"),
        "sidebar-collapsed": v("sidebar-w-collapsed"),
        "kanban-col": "280px",
        "detail-left": "360px",
        "detail-left-laptop": "320px",
        "filter-drawer": "360px",
        "notif-menu": "380px",
      },
      minWidth: { "kanban-col": "260px", kpi: "200px" },
      maxWidth: {
        content: "1280px",
        form: "560px",
        search: "420px",
        empty: "360px",
        "modal-sm": "420px",
        "modal-md": "480px",
        "modal-lg": "640px",
        drawer: "640px",
        "filter-drawer": "360px",
      },
      height: { topbar: v("topbar-h"), control: v("control-h") },
      minHeight: { "page-header": "56px", control: v("control-h") },
      transitionTimingFunction: { out: "cubic-bezier(0, 0, 0.2, 1)" },
      gridTemplateColumns: { 12: "repeat(12, minmax(0, 1fr))" },
    },
  },
  plugins: [
    plugin(({ addVariant }) => {
      // Touch devices: controls grow to 44px (4.14, 10)
      addVariant("coarse", "@media (pointer: coarse)");
    }),
  ],
};

export default config;
