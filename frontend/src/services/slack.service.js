import api from "./api";

const SlackService = {
  /**
   * Get Slack OAuth authorization URL.
   * Redirects user to Slack to begin the OAuth flow.
   */
  async getAuthorizationUrl() {
    const { data } = await api.get("/slack/connect");
    return data.authorization_url;
  },

  /**
   * Check if the current user already has a connected Slack account.
   * Returns { connected: bool, team_name?, slack_user_id?, connected_at? }
   */
  async getStatus() {
    const { data } = await api.get("/slack/status");
    return data;
  },
};

export default SlackService;
