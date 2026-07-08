import { useState } from 'react'
import { Button } from '@mantine/core'
import { useDisclosure } from '@mantine/hooks'
import { IconPlus, IconBook } from '@tabler/icons-react'
import CourseList from './CourseList'
import CourseModal from './CourseModal'
import AuditToggle from '../../components/AuditToggle'

// In real app: const canCreate = usePermission('courses.create')
// const canEdit   = usePermission('courses.edit')
// const canDelete = usePermission('courses.delete')
const canCreate = true
const canEdit   = true
const canDelete = true

// Tables audited for the Courses page
const AUDIT_TABLES = ['courses']

export default function CoursesPage() {
  const [createOpen, { open: openCreate, close: closeCreate }] = useDisclosure(false)
  const [editTarget, setEditTarget] = useState(null)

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
            <IconBook size={20} color="var(--accent-blue)" />
            <h1 style={{
              fontSize: '1.5rem',
              fontWeight: 700,
              color: 'var(--text-primary)',
              letterSpacing: '-0.02em',
              margin: 0,
            }}>
              Courses
            </h1>
          </div>
          <p style={{ fontSize: '0.82rem', color: 'var(--text-secondary)', marginLeft: 30 }}>
            Manage training courses and their configurations.
          </p>
        </div>

        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <AuditToggle tables={AUDIT_TABLES} label="Courses Audit Trail" />

          {canCreate && (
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
              Create Course
            </Button>
          )}
        </div>
      </div>

      <CourseList
        canEdit={canEdit}
        canDelete={canDelete}
        onEdit={(course) => setEditTarget(course)}
      />

      <CourseModal
        opened={createOpen}
        onClose={closeCreate}
      />

      {editTarget && (
        <CourseModal
          opened={Boolean(editTarget)}
          onClose={() => setEditTarget(null)}
          course={editTarget}
        />
      )}
    </div>
  )
}