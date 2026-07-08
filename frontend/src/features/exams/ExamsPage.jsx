import { useState } from 'react'
import { Button } from '@mantine/core'
import { useDisclosure } from '@mantine/hooks'
import { IconPlus, IconClipboardList } from '@tabler/icons-react'
import ExamList from './ExamList'
import ExamModal from './ExamModal'
import AuditToggle from '../../components/AuditToggle'

// In real app: const canCreate = usePermission('exams.create')
// const canEdit   = usePermission('exams.edit')
// const canDelete = usePermission('exams.delete')
const canCreate = true
const canEdit   = true
const canDelete = true

// Tables audited for the Exams page
const AUDIT_TABLES = ['exams']

export default function ExamsPage() {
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
            <IconClipboardList size={20} color="var(--accent-blue)" />
            <h1 style={{
              fontSize: '1.5rem',
              fontWeight: 700,
              color: 'var(--text-primary)',
              letterSpacing: '-0.02em',
              margin: 0,
            }}>
              Exams
            </h1>
          </div>
          <p style={{ fontSize: '0.82rem', color: 'var(--text-secondary)', marginLeft: 30 }}>
            Manage examinations and assessments.
          </p>
        </div>

        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <AuditToggle tables={AUDIT_TABLES} label="Exams Audit Trail" />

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
              Create Exam
            </Button>
          )}
        </div>
      </div>

      <ExamList
        canEdit={canEdit}
        canDelete={canDelete}
        onEdit={(exam) => setEditTarget(exam)}
      />

      <ExamModal
        opened={createOpen}
        onClose={closeCreate}
      />

      {editTarget && (
        <ExamModal
          opened={Boolean(editTarget)}
          onClose={() => setEditTarget(null)}
          exam={editTarget}
        />
      )}
    </div>
  )
}
