import { IconConstruct, IconClock, IconPackage } from '@tabler/icons-react'

export default function WorkflowsPage() {
  return (
    <div>
      {/* Page Header */}
      <div style={{ marginBottom: 24 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 2 }}>
          <IconPackage size={20} color="var(--accent-blue)" />
          <h1 style={{
            fontSize: '1.5rem',
            fontWeight: 700,
            color: 'var(--text-primary)',
            letterSpacing: '-0.02em',
            margin: 0,
          }}>
            Workflows
          </h1>
        </div>
        <p style={{ fontSize: '0.82rem', color: 'var(--text-secondary)', marginLeft: 30 }}>
          Manage approval workflows and authorization stages.
        </p>
      </div>

      {/* Under Construction Placeholder */}
      <div style={{
        background: '#fff',
        border: '2px dashed var(--border-color)',
        borderRadius: 10,
        padding: 60,
        textAlign: 'center',
      }}>
        <div style={{
          display: 'flex',
          flexDirection: 'column',
          alignItems: 'center',
          gap: 20,
        }}>
          {/* Icon */}
          <div style={{
            width: 80,
            height: 80,
            borderRadius: 12,
            background: 'rgba(100, 116, 139, 0.08)',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
          }}>
            <IconConstruct size={40} stroke={1.5} color="var(--text-muted)" />
          </div>

          {/* Text */}
          <div>
            <h2 style={{
              fontSize: '1.2rem',
              fontWeight: 600,
              color: 'var(--text-primary)',
              margin: '0 0 8px 0',
            }}>
              Workflow Management
            </h2>
            <p style={{
              fontSize: '0.82rem',
              color: 'var(--text-secondary)',
              margin: 0,
              maxWidth: 400,
            }}>
              This feature is currently under construction. We're building a comprehensive workflow authorization system to manage approval stages and permissions.
            </p>
          </div>

          {/* Coming Soon Badge */}
          <div style={{
            display: 'flex',
            alignItems: 'center',
            gap: 6,
            padding: '8px 14px',
            background: '#f0f9ff',
            borderRadius: 6,
            border: '1px solid #bfdbfe',
            marginTop: 8,
          }}>
            <IconClock size={14} color="var(--accent-blue)" />
            <span style={{
              fontSize: '0.75rem',
              fontWeight: 500,
              color: 'var(--accent-blue)',
            }}>
              Coming Soon
            </span>
          </div>
        </div>
      </div>

      {/* Feature Preview */}
      <div style={{ marginTop: 32 }}>
        <h3 style={{
          fontSize: '0.92rem',
          fontWeight: 600,
          color: 'var(--text-primary)',
          marginBottom: 12,
          marginTop: 0,
        }}>
          Planned Features
        </h3>
        <div style={{
          display: 'grid',
          gridTemplateColumns: 'repeat(auto-fit, minmax(250px, 1fr))',
          gap: 12,
        }}>
          {[
            { name: 'Certificate Issuance', stages: 4 },
            { name: 'TRO Generation', stages: 4 },
            { name: 'Attendance Signoff', stages: 3 },
            { name: 'Practical Assessment Signoff', stages: 5 },
            { name: 'Instructor Leave Approval', stages: 3 },
          ].map((workflow, idx) => (
            <div
              key={idx}
              style={{
                background: '#f8fafc',
                border: '1px solid var(--border-color)',
                borderRadius: 8,
                padding: 14,
              }}
            >
              <p style={{
                fontSize: '0.82rem',
                fontWeight: 500,
                color: 'var(--text-primary)',
                margin: '0 0 6px 0',
              }}>
                {workflow.name}
              </p>
              <p style={{
                fontSize: '0.7rem',
                color: 'var(--text-secondary)',
                margin: 0,
              }}>
                {workflow.stages} approval stages
              </p>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}
