import { NavLink, useLocation } from "react-router-dom";
import {
  LayoutDashboard,
  ShieldCheck,
  LayoutGrid,
  Users,
  BookOpen,
  ClipboardList,
  DollarSign,
  GitBranch,
  Lock,
  Layers,
  Video,
} from "lucide-react";
import { SidebarPermissionFilter } from "./SidebarPermissionFilter";
import { useAuth } from "../hooks/useAuth";

// ── Icon registry ──────────────────────────────────────────────────────
// Maps string icon names (from sidebar.js config) to Lucide components
const ICON_MAP = {
  LayoutDashboard,
  ShieldCheck,
  LayoutGrid,
  Users,
  BookOpen,
  ClipboardList,
  DollarSign,
  GitBranch,
  Lock,
  Layers,
  Video,
};

function NavIcon({ name, size = 16 }) {
  const Icon = ICON_MAP[name] || Lock;
  return <Icon size={size} strokeWidth={1.75} />;
}

// ── Single nav item ────────────────────────────────────────────────────
function SidebarItem({ item }) {
  const location = useLocation();
  const isActive =
    item.path === "/"
      ? location.pathname === "/"
      : location.pathname.startsWith(item.path);

  return (
    <NavLink
      to={item.path}
      className={`sidebar-nav-item${isActive ? " active" : ""}`}
      style={{ textDecoration: "none" }}
    >
      <NavIcon name={item.icon} size={16} />
      <span>{item.label}</span>
    </NavLink>
  );
}

// ── Main Sidebar ───────────────────────────────────────────────────────
export function Sidebar() {
  const { user } = useAuth();

  return (
    <aside className="sidebar">
      {/* Logo */}
      <div className="sidebar-logo">
        <div className="sidebar-logo-icon">
          <ShieldCheck size={20} color="#fff" strokeWidth={2} />
        </div>
        <div>
          <div className="sidebar-logo-text">AATO</div>
          <div className="sidebar-logo-sub">Authz POC</div>
        </div>
      </div>

      {/* Nav */}
      <nav className="sidebar-nav">
        <SidebarPermissionFilter>
          {({ topItems, sections }) => (
            <>
              {/* Always-visible top items (Dashboard) */}
              {topItems.map((item) => (
                <SidebarItem key={item.id} item={item} />
              ))}

              {/* Permission-filtered sections */}
              {sections.map((section, idx) => (
                <div key={idx}>
                  {section.label && (
                    <div className="sidebar-section-label">{section.label}</div>
                  )}
                  {section.items.map((item) => (
                    <SidebarItem key={item.id} item={item} />
                  ))}
                </div>
              ))}
            </>
          )}
        </SidebarPermissionFilter>
      </nav>

      {/* Footer — user info */}
      <div
        style={{
          padding: "12px 16px",
          borderTop: "1px solid #1e293b",
          display: "flex",
          alignItems: "center",
          gap: 10,
        }}
      >
        <div
          style={{
            width: 30,
            height: 30,
            borderRadius: "50%",
            background: "#1d4ed8",
            display: "flex",
            alignItems: "center",
            justifyContent: "center",
            fontSize: "0.75rem",
            fontWeight: 700,
            color: "#fff",
            flexShrink: 0,
            textTransform: "uppercase",
          }}
        >
          {user?.name?.charAt(0) ?? "?"}
        </div>
        <div style={{ minWidth: 0 }}>
          <div
            className="truncate"
            style={{ fontSize: "0.78rem", fontWeight: 600, color: "#e2e8f0" }}
          >
            {user?.name ?? "Unknown"}
          </div>
          <div
            className="truncate"
            style={{ fontSize: "0.68rem", color: "#64748b" }}
          >
            {user?.is_admin ? "Administrator" : "Staff"}
          </div>
        </div>
      </div>
    </aside>
  );
}
