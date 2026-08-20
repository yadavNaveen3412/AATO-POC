import { useEffect, useState } from "react";
import {
  Alert,
  Button,
  Center,
  Group,
  Loader,
  Select,
  Stack,
} from "@mantine/core";
import { useDisclosure } from "@mantine/hooks";
import { IconFiles, IconInfoCircle, IconUpload } from "@tabler/icons-react";
import { PermissionGuard } from "../../components/PermissionGuard";
import { PERMISSIONS } from "../../constants/permissions";
import { useCourses } from "../../hooks/useCourses";
import {
  useContentPackages,
  useLaunchPackage,
  usePublishPackage,
} from "../../hooks/useContentPackages";
import AuditToggle from "../../components/AuditToggle";
import PackageUploadModal from "./PackageUploadModal";
import PackageVersionList from "./PackageVersionList";
import PackageSessionsDrawer from "./PackageSessionsDrawer";
import PackagePlayer from "./PackagePlayer";

// The two tables the database-native audit engine shadows for this feature.
// content_package_statements is deliberately absent: it is already append-only
// and shadowing it would double every write for no evidence it does not carry.
const AUDIT_TABLES = ["content_packages", "content_package_sessions"];

export default function ContentPage() {
  const [courseId, setCourseId] = useState(null);
  const [uploadOpen, { open: openUpload, close: closeUpload }] = useDisclosure(false);
  const [sessionsFor, setSessionsFor] = useState(null);
  const [playing, setPlaying] = useState(null);

  const { data: courses = [], isLoading: coursesLoading } = useCourses();
  const { data: packages = [], isLoading: packagesLoading } = useContentPackages(courseId);

  const publish = usePublishPackage(courseId);
  const launch = useLaunchPackage();

  // Land on a course rather than an empty screen.
  useEffect(() => {
    if (!courseId && courses.length > 0) {
      setCourseId(courses[0].id);
    }
  }, [courses, courseId]);

  const handleLaunch = (pkg) => {
    launch.mutate(pkg.id, {
      onSuccess: (data) => setPlaying({ launch: data, title: pkg.title }),
    });
  };

  return (
    <div>
      <Group justify="space-between" align="flex-start" mb="lg">
        <div>
          <Group gap={10} mb={2}>
            <IconFiles size={20} color="var(--accent-blue)" />
            <h1
              style={{
                fontSize: "1.5rem",
                fontWeight: 700,
                color: "var(--text-primary)",
                letterSpacing: "-0.02em",
                margin: 0,
              }}
            >
              Course Content
            </h1>
          </Group>
          <p
            style={{
              fontSize: "0.82rem",
              color: "var(--text-secondary)",
              marginLeft: 30,
            }}
          >
            Interactive content published from Articulate, versioned and
            delivered here.
          </p>
        </div>

        <Group gap={10}>
          <AuditToggle tables={AUDIT_TABLES} label="Content Audit Trail" />

          <PermissionGuard permission={PERMISSIONS.CONTENT_UPLOAD}>
            <Button
              leftSection={<IconUpload size={14} />}
              size="sm"
              onClick={openUpload}
              disabled={!courseId}
            >
              Upload package
            </Button>
          </PermissionGuard>
        </Group>
      </Group>

      <Stack gap="md">
        <Select
          label="Course"
          placeholder={coursesLoading ? "Loading…" : "Select a course"}
          data={courses.map((course) => ({
            value: course.id,
            label: course.title,
          }))}
          value={courseId}
          onChange={setCourseId}
          searchable
          style={{ maxWidth: 380 }}
        />

        <Alert
          variant="light"
          color="gray"
          icon={<IconInfoCircle size={16} />}
        >
          Authoring stays in Articulate — there is no API to create courses from
          here. An upload lands as a draft and reaches learners only once a
          second person approves it.
        </Alert>

        {packagesLoading && courseId ? (
          <Center py="xl">
            <Loader size="sm" />
          </Center>
        ) : (
          <PackageVersionList
            packages={packages}
            courseId={courseId}
            approvingId={publish.isPending ? publish.variables : null}
            launchingId={launch.isPending ? launch.variables : null}
            onApprove={(pkg) => publish.mutate(pkg.id)}
            onLaunch={handleLaunch}
            onViewSessions={setSessionsFor}
          />
        )}
      </Stack>

      <PackageUploadModal
        opened={uploadOpen}
        onClose={closeUpload}
        courseId={courseId}
      />

      <PackageSessionsDrawer
        pkg={sessionsFor}
        onClose={() => setSessionsFor(null)}
      />

      {playing && (
        <PackagePlayer
          launch={playing.launch}
          packageTitle={playing.title}
          onClose={() => setPlaying(null)}
        />
      )}
    </div>
  );
}
