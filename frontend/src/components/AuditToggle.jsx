import { useState, useEffect, useCallback } from 'react'
import { Tooltip, Loader } from '@mantine/core'
import { IconShieldCheck, IconShieldOff } from '@tabler/icons-react'
import AuditService from '../services/audit.service'

/**
 * AuditToggle
 *
 * A self-contained toggle that:
 *   1. On mount, fetches the current audit status for the given `tables`.
 *   2. Displays a styled switch showing ON / OFF.
 *   3. On toggle, calls POST /audit/toggle and updates local state.
 *
 * Props:
 *   tables   {string[]}  e.g. ['users', 'user_roles'] or ['courses']
 *   label    {string}    Tooltip / aria label  (e.g. "Users Audit Trail")
 */
export default function AuditToggle({ tables, label }) {
  const [enabled, setEnabled]   = useState(false)
  const [loading, setLoading]   = useState(true)
  const [toggling, setToggling] = useState(false)

  // ── Initial fetch ────────────────────────────────────────────────────
  useEffect(() => {
    let cancelled = false

    ;(async () => {
      try {
        const status = await AuditService.getStatus(tables)
        if (cancelled) return
        // Consider "enabled" only if ALL tables in the group are enabled
        const allEnabled = tables.every((t) => status[t] === true)
        setEnabled(allEnabled)
      } catch {
        // Silently fail — toggle stays OFF
      } finally {
        if (!cancelled) setLoading(false)
      }
    })()

    return () => { cancelled = true }
  }, [tables.join(',')])   // re-run if tables list changes

  // ── Toggle handler ───────────────────────────────────────────────────
  const handleToggle = useCallback(async () => {
    if (toggling) return
    setToggling(true)
    const next = !enabled
    try {
      await AuditService.toggle(tables, next)
      setEnabled(next)
    } catch {
      // Revert on failure — user will see switch snap back
    } finally {
      setToggling(false)
    }
  }, [enabled, toggling, tables])

  // ── Render ───────────────────────────────────────────────────────────
  const tooltipText = enabled
    ? `${label}: ON — click to disable`
    : `${label}: OFF — click to enable`

  return (
    <Tooltip label={tooltipText} position="bottom" withArrow>
      <button
        onClick={handleToggle}
        disabled={loading || toggling}
        aria-label={tooltipText}
        style={{
          display:        'flex',
          alignItems:     'center',
          gap:            8,
          background:     enabled ? 'var(--success)' : 'var(--border-color-strong)',
          border:         'none',
          borderRadius:   20,
          padding:        '5px 12px 5px 8px',
          cursor:         (loading || toggling) ? 'not-allowed' : 'pointer',
          transition:     'background 0.25s ease',
          opacity:        (loading || toggling) ? 0.75 : 1,
          userSelect:     'none',
        }}
      >
        {/* Track knob */}
        <span style={{
          display:        'flex',
          alignItems:     'center',
          justifyContent: 'center',
          width:          22,
          height:         22,
          background:     '#ffffff',
          borderRadius:   '50%',
          boxShadow:      '0 1px 4px rgba(0,0,0,0.18)',
          transition:     'transform 0.2s ease',
          flexShrink:     0,
        }}>
          {(loading || toggling) ? (
            <Loader size={10} color={enabled ? 'green' : 'gray'} />
          ) : enabled ? (
            <IconShieldCheck size={12} color="var(--success)" />
          ) : (
            <IconShieldOff size={12} color="var(--text-secondary)" />
          )}
        </span>

        {/* Label */}
        <span style={{
          fontSize:   '0.75rem',
          fontWeight: 600,
          color:      enabled ? '#ffffff' : 'var(--text-secondary)',
          letterSpacing: '0.02em',
          transition: 'color 0.2s ease',
          whiteSpace: 'nowrap',
        }}>
          Audit Trail {enabled ? 'ON' : 'OFF'}
        </span>
      </button>
    </Tooltip>
  )
}
