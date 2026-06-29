import { IconCreditCard, IconTrendingUp, IconFileInvoice, IconWallet } from '@tabler/icons-react'

const FINANCE_METRICS = [
  {
    id: 1,
    title: 'Outstanding Teacher Payments',
    amount: '₹45,28,000',
    description: 'Pending payments to instructors',
    icon: IconCreditCard,
    color: '#FF6B6B',
    trend: '+2.5% from last month',
  },
  {
    id: 2,
    title: 'Outstanding Learner Fees',
    amount: '₹12,85,000',
    description: 'Unpaid student fees',
    icon: IconWallet,
    color: '#FFA94D',
    trend: '-1.2% from last month',
  },
  {
    id: 3,
    title: 'Pending Invoices',
    amount: '₹8,92,000',
    description: 'Invoices awaiting payment',
    icon: IconFileInvoice,
    color: '#4ECDC4',
    trend: '+5.8% from last month',
  },
  {
    id: 4,
    title: 'Collected Revenue',
    amount: '₹1,24,56,000',
    description: 'Total revenue this quarter',
    icon: IconTrendingUp,
    color: '#2ECC71',
    trend: '+12.3% from last quarter',
  },
]

export default function FinancePage() {
  return (
    <div>
      {/* Page Header */}
      <div style={{ marginBottom: 24 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 2 }}>
          <IconWallet size={20} color="var(--accent-blue)" />
          <h1 style={{
            fontSize: '1.5rem',
            fontWeight: 700,
            color: 'var(--text-primary)',
            letterSpacing: '-0.02em',
            margin: 0,
          }}>
            Finance Dashboard
          </h1>
        </div>
        <p style={{ fontSize: '0.82rem', color: 'var(--text-secondary)', marginLeft: 30 }}>
          View financial metrics and payment status.
        </p>
      </div>

      {/* Metrics Grid */}
      <div style={{
        display: 'grid',
        gridTemplateColumns: 'repeat(auto-fit, minmax(280px, 1fr))',
        gap: 16,
      }}>
        {FINANCE_METRICS.map((metric) => (
          <MetricCard key={metric.id} metric={metric} />
        ))}
      </div>

      {/* Summary Section */}
      <div style={{ marginTop: 32 }}>
        <div style={{
          background: '#fff',
          border: '1px solid var(--border-color)',
          borderRadius: 10,
          padding: 20,
        }}>
          <h3 style={{
            fontSize: '0.92rem',
            fontWeight: 600,
            color: 'var(--text-primary)',
            marginBottom: 16,
            marginTop: 0,
          }}>
            Summary
          </h3>
          <div style={{
            display: 'grid',
            gridTemplateColumns: '1fr 1fr',
            gap: 20,
          }}>
            <div>
              <p style={{
                fontSize: '0.72rem',
                textTransform: 'uppercase',
                letterSpacing: '0.05em',
                color: 'var(--text-secondary)',
                marginBottom: 6,
              }}>Total Outstanding</p>
              <p style={{
                fontSize: '1.2rem',
                fontWeight: 700,
                color: 'var(--text-primary)',
                margin: 0,
              }}>₹58,13,000</p>
            </div>
            <div>
              <p style={{
                fontSize: '0.72rem',
                textTransform: 'uppercase',
                letterSpacing: '0.05em',
                color: 'var(--text-secondary)',
                marginBottom: 6,
              }}>Net Position</p>
              <p style={{
                fontSize: '1.2rem',
                fontWeight: 700,
                color: '#2ECC71',
                margin: 0,
              }}>₹66,43,000</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}

function MetricCard({ metric }) {
  const Icon = metric.icon
  return (
    <div style={{
      background: '#fff',
      border: '1px solid var(--border-color)',
      borderRadius: 10,
      padding: 20,
      transition: 'all 0.2s ease',
      cursor: 'pointer',
      position: 'relative',
      overflow: 'hidden',
    }}
      onMouseEnter={(e) => {
        e.currentTarget.style.boxShadow = '0 8px 24px rgba(0, 0, 0, 0.08)'
        e.currentTarget.style.borderColor = metric.color + '40'
        e.currentTarget.style.transform = 'translateY(-2px)'
      }}
      onMouseLeave={(e) => {
        e.currentTarget.style.boxShadow = 'none'
        e.currentTarget.style.borderColor = 'var(--border-color)'
        e.currentTarget.style.transform = 'translateY(0)'
      }}>
      {/* Background accent */}
      <div style={{
        position: 'absolute',
        top: 0,
        right: 0,
        width: 80,
        height: 80,
        background: metric.color + '08',
        borderRadius: '0 0 0 100%',
        pointerEvents: 'none',
      }} />

      {/* Content */}
      <div style={{ position: 'relative', zIndex: 1 }}>
        <div style={{
          display: 'flex',
          alignItems: 'flex-start',
          justifyContent: 'space-between',
          marginBottom: 12,
        }}>
          <div>
            <p style={{
              fontSize: '0.72rem',
              textTransform: 'uppercase',
              letterSpacing: '0.05em',
              color: 'var(--text-secondary)',
              margin: 0,
              marginBottom: 6,
            }}>
              {metric.title}
            </p>
            <p style={{
              fontSize: '1.4rem',
              fontWeight: 700,
              color: metric.color,
              margin: 0,
              marginBottom: 4,
            }}>
              {metric.amount}
            </p>
          </div>
          <div style={{
            width: 44,
            height: 44,
            borderRadius: 8,
            background: metric.color + '15',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
          }}>
            <Icon size={20} color={metric.color} stroke={1.5} />
          </div>
        </div>

        <p style={{
          fontSize: '0.75rem',
          color: 'var(--text-secondary)',
          margin: 0,
          marginBottom: 8,
        }}>
          {metric.description}
        </p>

        <p style={{
          fontSize: '0.7rem',
          color: metric.trend.includes('-') ? '#FF6B6B' : '#2ECC71',
          fontWeight: 500,
          margin: 0,
        }}>
          {metric.trend}
        </p>
      </div>
    </div>
  )
}
