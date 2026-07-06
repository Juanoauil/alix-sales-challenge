---
name: Enterprise Logic
colors:
  surface: '#f7f9fb'
  surface-dim: '#d8dadc'
  surface-bright: '#f7f9fb'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#f2f4f6'
  surface-container: '#eceef0'
  surface-container-high: '#e6e8ea'
  surface-container-highest: '#e0e3e5'
  on-surface: '#191c1e'
  on-surface-variant: '#434653'
  inverse-surface: '#2d3133'
  inverse-on-surface: '#eff1f3'
  outline: '#737784'
  outline-variant: '#c3c6d5'
  surface-tint: '#2359bd'
  primary: '#00347f'
  on-primary: '#ffffff'
  primary-container: '#0249ad'
  on-primary-container: '#a8c0ff'
  inverse-primary: '#b1c6ff'
  secondary: '#515f74'
  on-secondary: '#ffffff'
  secondary-container: '#d5e3fc'
  on-secondary-container: '#57657a'
  tertiary: '#662100'
  on-tertiary: '#ffffff'
  tertiary-container: '#8c3100'
  on-tertiary-container: '#ffad8d'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#d9e2ff'
  primary-fixed-dim: '#b1c6ff'
  on-primary-fixed: '#001946'
  on-primary-fixed-variant: '#00419d'
  secondary-fixed: '#d5e3fc'
  secondary-fixed-dim: '#b9c7df'
  on-secondary-fixed: '#0d1c2e'
  on-secondary-fixed-variant: '#3a485b'
  tertiary-fixed: '#ffdbce'
  tertiary-fixed-dim: '#ffb599'
  on-tertiary-fixed: '#370e00'
  on-tertiary-fixed-variant: '#7f2b00'
  background: '#f7f9fb'
  on-background: '#191c1e'
  surface-variant: '#e0e3e5'
typography:
  display-lg:
    fontFamily: Inter
    fontSize: 36px
    fontWeight: '700'
    lineHeight: 44px
    letterSpacing: -0.02em
  headline-lg:
    fontFamily: Inter
    fontSize: 28px
    fontWeight: '600'
    lineHeight: 36px
    letterSpacing: -0.01em
  headline-md:
    fontFamily: Inter
    fontSize: 20px
    fontWeight: '600'
    lineHeight: 28px
  body-lg:
    fontFamily: Inter
    fontSize: 16px
    fontWeight: '400'
    lineHeight: 24px
  body-md:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: '400'
    lineHeight: 20px
  body-sm:
    fontFamily: Inter
    fontSize: 12px
    fontWeight: '400'
    lineHeight: 16px
  label-md:
    fontFamily: Inter
    fontSize: 13px
    fontWeight: '600'
    lineHeight: 18px
    letterSpacing: 0.05em
  data-mono:
    fontFamily: JetBrains Mono
    fontSize: 14px
    fontWeight: '500'
    lineHeight: 20px
rounded:
  sm: 0.125rem
  DEFAULT: 0.25rem
  md: 0.375rem
  lg: 0.5rem
  xl: 0.75rem
  full: 9999px
spacing:
  base: 4px
  xs: 4px
  sm: 8px
  md: 16px
  lg: 24px
  xl: 32px
  gutter: 20px
  container-margin: 32px
---

## Brand & Style

The design system is engineered for high-density enterprise environments where data clarity and operational speed are paramount. The brand personality is authoritative, reliable, and precise, utilizing a **Corporate Modern** aesthetic.

The visual language prioritizes utility over decoration. It employs a structured layout, generous but purposeful white space, and a refined color palette to reduce cognitive load during long-term usage. The goal is to create a "glass-box" experience where the interface recedes, allowing sales data, metrics, and workflows to take center stage.

## Colors

The palette is anchored by a deep **Corporate Blue** (#0249AD) for primary actions and brand presence, conveying stability. This is balanced by a comprehensive range of **Slate Grays** used for text, iconography, and structural borders.

- **Primary:** Used for main calls-to-action, active states, and progress indicators.
- **Neutral/Slate:** Foundations are built on `Slate-50` for backgrounds and `Slate-900` for primary headings.
- **Semantic States:** Specifically tuned for data visualization. Success (Green) indicates met quotas or positive trends; Warning (Amber) signals stagnation or pending approvals; Danger (Red) highlights missed targets or system errors.
- **Surface Tints:** Use subtle shifts in gray to differentiate the sidebar, header, and main content canvas.

## Typography

**Inter** is the workhorse of this design system, chosen for its exceptional legibility in data-heavy tables and complex forms.

- **Headlines:** Use tighter letter spacing and semi-bold weights to create a strong hierarchy.
- **Body Text:** The standard is `body-md` (14px), providing an ideal balance between readability and information density.
- **Labels:** Small caps or increased letter spacing should be used for table headers and section descriptors to differentiate them from actionable data.
- **Data Mono:** For currency, ID numbers, and SKU codes, a monospaced font (JetBrains Mono) is recommended to ensure vertical alignment of digits in tables.

## Layout & Spacing

The layout follows a **Fluid Grid** model with a 12-column system.

- **Sidebar:** Fixed at 280px to maintain consistent navigation, collapsible to 64px (icon-only) for focused data work.
- **Canvas:** The main content area uses a fluid width with a maximum container cap of 1600px to prevent excessive line lengths on ultra-wide monitors.
- **Rhythm:** An 8px linear scale (4px for micro-adjustments) governs all margins and padding.
- **Data Density:** In "Compact Mode" (standard for sales tables), vertical padding is reduced to 8px to maximize the number of rows visible above the fold.

## Elevation & Depth

This design system utilizes **Tonal Layering** supplemented by **Low-Contrast Outlines**.

Depth is communicated through surface color shifts rather than heavy shadows. The background sits at the lowest level (`Slate-50`). Cards and main containers sit on a white surface with a 1px border (`Slate-200`).

**Shadows:**
When used (e.g., for dropdowns or modals), shadows are highly diffused and tinted with the secondary slate color to avoid a "dirty" appearance.

- **Level 1 (Cards):** No shadow, 1px border.
- **Level 2 (Dropdowns):** 0px 4px 12px rgba(15, 23, 42, 0.08).
- **Level 3 (Modals):** 0px 12px 32px rgba(15, 23, 42, 0.12).

## Shapes

The design system uses **Soft** roundedness (4px) to maintain a professional, architectural feel.

- **Small Components (Buttons, Inputs, Badges):** 4px (0.25rem).
- **Medium Components (Cards, Modals):** 8px (0.5rem).
- **Interactive States:** Focus rings should follow the component's radius with a 2px offset.
  Square corners are avoided to prevent the UI from feeling dated (Brutalist), while highly rounded "pill" shapes are avoided to prevent it from feeling like a consumer-facing app.

## Components

### Buttons

Primary buttons use the Brand Blue with white text. Secondary buttons use a white background with a Slate-200 border. Transitions should be a subtle `150ms ease-in-out` for hover and active states.

### Data Tables

The core component of the system.

- **Headers:** Sticky position, Slate-50 background, 12px uppercase labels.
- **Rows:** Subtle highlight on hover (`Slate-50`). High-contrast text for primary data (e.g., Lead Name).
- **Cells:** Vertical dividers are omitted; horizontal lines are 1px Slate-100.

### Input Fields

Inputs must have clear focus states using the Primary Blue color. Labels are positioned above the field. Validation messages use the semantic Success/Danger tokens.

### Badges / Chips

Used for status markers (e.g., "Closed", "In Progress"). These use a low-opacity background of the semantic color with high-contrast text (e.g., Success Badge: 10% Green bg, 100% Green text).

### Metrics Cards

Feature a large `display-lg` value, a `label-md` title, and a small sparkline or percentage indicator using semantic colors to show period-over-period growth or decline.
