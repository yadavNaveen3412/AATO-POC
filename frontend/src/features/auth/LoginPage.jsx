import { useState } from "react";
import { useNavigate, useLocation } from "react-router-dom";
import {
  TextInput,
  PasswordInput,
  Button,
  Stack,
  Text,
  Alert,
} from "@mantine/core";
import { ShieldCheck, AlertCircle } from "lucide-react";
import { useAuth } from "../../hooks/useAuth";
import { ROUTES } from "../../constants/routes";
import { isStaff } from "../../utils/role.utils";

export default function LoginPage() {
  const { login } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();

  const from = location.state?.from?.pathname || ROUTES.DASHBOARD;

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);

  async function handleSubmit(e) {
    e.preventDefault();
    setError("");

    if (!email || !password) {
      setError("Please enter your email and password.");
      return;
    }

    setLoading(true);
    try {
      const signedIn = await login({ email, password });

      /*
       * Staff and learners use different applications, so sign-in has to choose
       * one. `from` is only honoured for staff: a learner who was bounced off a
       * staff URL would otherwise be sent straight back to it, and ping-pong
       * between the login page and ProtectedRoute's redirect.
       */
      navigate(isStaff(signedIn) ? from : ROUTES.LEARNER_MEETINGS, { replace: true });
    } catch (err) {
      setError(err.message || "Invalid credentials. Please try again.");
    } finally {
      setLoading(false);
    }
  }

  return (
    <div className="login-page">
      <div className="login-card">
        {/* Logo */}
        <div className="login-logo-wrap">
          <div className="login-logo-icon">
            <ShieldCheck size={22} color="#fff" strokeWidth={2} />
          </div>
          <div>
            <div className="login-title">AuthAdmin</div>
            <div className="login-subtitle">RBAC & Workflow POC</div>
          </div>
        </div>

        {/* Form */}
        <form onSubmit={handleSubmit}>
          <Stack gap="md">
            {error && (
              <Alert
                icon={<AlertCircle size={15} />}
                color="red"
                variant="light"
                radius="sm"
                py="xs"
              >
                <Text size="xs">{error}</Text>
              </Alert>
            )}

            <TextInput
              label="Email address"
              placeholder="you@example.com"
              value={email}
              onChange={(e) => setEmail(e.currentTarget.value)}
              type="email"
              autoComplete="email"
              required
              size="sm"
              styles={{
                label: { fontWeight: 500, fontSize: "0.8rem", marginBottom: 4 },
              }}
            />

            <PasswordInput
              label="Password"
              placeholder="••••••••"
              value={password}
              onChange={(e) => setPassword(e.currentTarget.value)}
              autoComplete="current-password"
              required
              size="sm"
              styles={{
                label: { fontWeight: 500, fontSize: "0.8rem", marginBottom: 4 },
              }}
            />

            <Button
              type="submit"
              fullWidth
              size="sm"
              mt="xs"
              loading={loading}
              style={{ background: "var(--accent-blue)", marginTop: 8 }}
            >
              Sign in
            </Button>
          </Stack>
        </form>

        <Text size="xs" c="dimmed" ta="center" mt="lg">
          Authorization & Workflow Management POC
        </Text>
      </div>
    </div>
  );
}
