import { createTheme } from "@mantine/core";

export const theme = createTheme({
  primaryColor: "blue",
  primaryShade: 6,

  fontFamily: "DM Sans, Inter, sans-serif",
  fontFamilyMonospace: "JetBrains Mono, monospace",
  headingFontFamily: "DM Sans, Inter, sans-serif",

  colors: {
    // Override blue to match the screenshots' accent color
    blue: [
      "#e8f3ff",
      "#cde0ff",
      "#9dbeff",
      "#6899ff",
      "#3f7aff",
      "#2563ff",
      "#1d4ed8", // primary
      "#1740b0",
      "#12338c",
      "#0d276b",
    ],
  },

  defaultRadius: "sm",

  components: {
    Button: {
      defaultProps: {
        fw: 500,
      },
      styles: {
        root: {
          letterSpacing: "0.01em",
        },
      },
    },

    NavLink: {
      styles: {
        root: {
          borderRadius: "6px",
        },
      },
    },

    Modal: {
      defaultProps: {
        radius: "md",
        shadow: "xl",
      },
    },

    Table: {
      defaultProps: {
        striped: false,
        highlightOnHover: true,
        withTableBorder: true,
        withColumnBorders: true,
        verticalSpacing: "sm",
        horizontalSpacing: "md",
      },
    },

    TextInput: {
      defaultProps: {
        radius: "sm",
      },
    },

    Select: {
      defaultProps: {
        radius: "sm",
      },
    },

    Checkbox: {
      defaultProps: {
        color: "blue.6",
      },
    },

    Badge: {
      defaultProps: {
        radius: "sm",
      },
    },

    Card: {
      defaultProps: {
        radius: "md",
        shadow: "sm",
        withBorder: true,
      },
    },

    Paper: {
      defaultProps: {
        radius: "md",
        shadow: "xs",
      },
    },

    Tabs: {
      styles: {
        tab: {
          fontWeight: 500,
          fontSize: "0.875rem",
        },
      },
    },
  },

  other: {
    sidebarWidth: 248,
    headerHeight: 60,
    sidebarBg: "#0f172a",
    sidebarTextColor: "#94a3b8",
    sidebarActiveColor: "#ffffff",
    sidebarActiveBg: "#1e40af",
    sidebarHoverBg: "#1e293b",
  },
});
