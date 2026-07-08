import { useState } from 'react'
import { Button } from '@mantine/core'
import { useDisclosure } from '@mantine/hooks'
import { IconPlus, IconUsers } from '@tabler/icons-react'
import UserList from './UserList'
import CreateUserModal from './CreateUserModal'
import AuditToggle from '../../components/AuditToggle'

// Tables audited together for the Users page
const AUDIT_TABLES = ['users', 'user_roles']

export default function UsersPage() {
  const [createOpen, { open: openCreate, close: closeCreate }] = useDisclosure(false)
  const [editTarget, setEditTarget] = useState(null)

  const handleEdit = (user) => setEditTarget(user)
  const handleCloseEdit = () => setEditTarget(null)

  return (
    <div>
      {/* Page Header */}
      <div style={{
        display: 'flex',
        alignItems: 'flex-start',
        justifyContent: 'space-between',
        marginBottom: 24,
      }}>
        <div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 2 }}>
            <IconUsers size={20} color="var(--accent-blue)" />
            <h1 style={{
              fontSize: '1.5rem',
              fontWeight: 700,
              color: 'var(--text-primary)',
              letterSpacing: '-0.02em',
              margin: 0,
            }}>
              Users
            </h1>
          </div>
          <p style={{ fontSize: '0.82rem', color: 'var(--text-secondary)', marginLeft: 30 }}>
            Manage user accounts and role assignments.
          </p>
        </div>

        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <AuditToggle tables={AUDIT_TABLES} label="Users Audit Trail" />

          <Button
            leftSection={<IconPlus size={14} />}
            size="sm"
            onClick={openCreate}
            styles={{
              root: {
                background: 'var(--accent-blue)',
                fontSize: '0.82rem',
                fontWeight: 600,
                height: 36,
              },
            }}
          >
            Create User
          </Button>
        </div>
      </div>

      {/* User list */}
      <UserList onEdit={handleEdit} />

      {/* Create modal */}
      <CreateUserModal
        opened={createOpen}
        onClose={closeCreate}
      />

      {/* Edit modal */}
      {editTarget && (
        <CreateUserModal
          opened={Boolean(editTarget)}
          onClose={handleCloseEdit}
          user={editTarget}
        />
      )}
    </div>
  )
}