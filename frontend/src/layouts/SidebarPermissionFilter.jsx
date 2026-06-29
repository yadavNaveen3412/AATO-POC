import { usePermission } from "../hooks/usePermission";
import { SIDEBAR_ITEMS, SIDEBAR_TOP_ITEMS } from "../constants/sidebar";

/**
 * SidebarPermissionFilter
 *
 * A logic-only component (render prop pattern) that filters sidebar nav items
 * based on the current user's permissions.
 *
 * Usage:
 *   <SidebarPermissionFilter>
 *     {({ topItems, filteredItems, sections }) => ( ... )}
 *   </SidebarPermissionFilter>
 *
 * Returns:
 *   topItems      — always-visible items (Dashboard)
 *   filteredItems — permission-filtered main nav items
 *   sections      — filteredItems grouped by section label for rendering
 */
export function SidebarPermissionFilter({ children }) {
  const { checkSidebar } = usePermission();

  const filteredItems = SIDEBAR_ITEMS.filter((item) => checkSidebar(item));

  // Group into sections for rendered output
  // Each section: { label: string | null, items: SidebarItem[] }
  const sections = [];
  let currentSection = null;

  filteredItems.forEach((item) => {
    if (item.section && item.section !== currentSection) {
      currentSection = item.section;
      sections.push({ label: item.section, items: [item] });
    } else {
      if (sections.length === 0) {
        sections.push({ label: null, items: [item] });
      } else {
        sections[sections.length - 1].items.push(item);
      }
    }
  });

  return children({
    topItems: SIDEBAR_TOP_ITEMS,
    filteredItems,
    sections,
  });
}
