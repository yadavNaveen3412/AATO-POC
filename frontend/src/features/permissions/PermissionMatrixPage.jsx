import { useState } from 'react'
import { Tabs } from '@mantine/core'
import { IconShield, IconUser } from '@tabler/icons-react'
import ByRoleTab from './ByRoleTab'
import ByUserTab from './ByUserTab'

export default function PermissionMatrixPage() {
  const [activeTab, setActiveTab] = useState('by-role')

  return (
    <div style={{ display: 'flex', flexDirection: 'column', height: '100%' }}>
      {/* Page Header */}
      <div style={{
        display: 'flex',
        alignItems: 'flex-start',
        justifyContent: 'space-between',
        marginBottom: 20,
      }}>
        <div>
          <h1 style={{
            fontSize: '1.5rem',
            fontWeight: 700,
            color: 'var(--text-primary)',
            letterSpacing: '-0.02em',
            margin: 0,
          }}>
            Permission Matrix
          </h1>
          <p style={{ fontSize: '0.82rem', color: 'var(--text-secondary)', marginTop: 2 }}>
            Module × action permissions per role or user. Save to apply.
          </p>
        </div>
      </div>

      {/* Tab switcher — pill style matching screenshot */}
      <div style={{
        background: '#fff',
        border: '1px solid var(--border-color)',
        borderRadius: 10,
        overflow: 'hidden',
        flex: 1,
        display: 'flex',
        flexDirection: 'column',
      }}>
        <Tabs
          value={activeTab}
          onChange={setActiveTab}
          style={{ flex: 1, display: 'flex', flexDirection: 'column' }}
        >
          {/* Pill-style tab bar */}
          <div style={{
            padding: '14px 16px 0',
            borderBottom: '1px solid var(--border-color)',
          }}>
            <div style={{
              display: 'inline-flex',
              background: '#f1f5f9',
              borderRadius: 8,
              padding: 3,
              gap: 2,
              marginBottom: 14,
            }}>
              <PillTab
                label="By Role"
                icon={<IconShield size={13} />}
                active={activeTab === 'by-role'}
                onClick={() => setActiveTab('by-role')}
              />
              <PillTab
                label="By User"
                icon={<IconUser size={13} />}
                active={activeTab === 'by-user'}
                onClick={() => setActiveTab('by-user')}
              />
            </div>
          </div>

          <Tabs.Panel value="by-role" style={{ flex: 1, overflow: 'hidden' }}>
            <ByRoleTab />
          </Tabs.Panel>

          <Tabs.Panel value="by-user" style={{ flex: 1, overflow: 'hidden' }}>
            <ByUserTab />
          </Tabs.Panel>
        </Tabs>
      </div>
    </div>
  )
}

function PillTab({ label, icon, active, onClick }) {
  return (
    <button
      onClick={onClick}
      style={{
        display: 'flex',
        alignItems: 'center',
        gap: 6,
        padding: '5px 14px',
        borderRadius: 6,
        border: 'none',
        cursor: 'pointer',
        fontSize: '0.8rem',
        fontWeight: 500,
        transition: 'all 0.15s ease',
        background: active ? '#fff' : 'transparent',
        color: active ? 'var(--text-primary)' : 'var(--text-muted)',
        boxShadow: active ? '0 1px 3px rgba(0,0,0,0.1)' : 'none',
      }}
    >
      {icon}
      {label}
    </button>
  )
}