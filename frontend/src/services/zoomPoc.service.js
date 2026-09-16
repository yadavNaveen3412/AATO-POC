import api from "./api";

const ZoomPocService = {
  /**
   * The classroom register, one tab at a time.
   *
   * ⚠️ `scope` IS A SERVER FILTER, NOT A CLIENT ONE. Which tab a class belongs
   * on is decided by the model's scopes — a browser comparing start_at with its
   * own clock would disagree with the learner's join gate the moment the two
   * clocks differed, and it is the server's clock that gate uses.
   *
   * Returns { items, live_count }. The count sizes the Live badge, and is what
   * makes somebody switch tabs at all: a class running that nobody has noticed
   * is the failure the badge exists to prevent.
   *
   * @param {'upcoming'|'live'|'past'} scope
   */
  async listMeetings(scope = "upcoming") {
    const { data } = await api.get("/zoom-poc/meetings", { params: { scope } });
    return data;
  },

  /**
   * Who a class can be assigned to.
   *
   * Holding the instructor role is the whole qualification — owning a Zoom
   * licence is not on the list, which is the entire argument for the pool.
   */
  async listInstructors() {
    const { data } = await api.get("/zoom-poc/instructors");
    return data;
  },

  /**
   * Book a class and assign it to an instructor.
   *
   * Throws with a 409 when every Zoom licence is already taken for that
   * window — the over-booking guard doing its job, not a fault. Six accounts at
   * one meeting each is six simultaneous classes, full stop.
   *
   * `instructor_user_id` is required, deliberately. Whoever schedules a class is
   * usually not the person teaching it, and defaulting to the caller would hand
   * the scheduler the only Start button on it.
   */
  async scheduleMeeting(payload) {
    const { data } = await api.post("/zoom-poc/meetings", payload);
    return data;
  },

  /**
   * Step one of the hand-off: an AATO URL, never a Zoom one.
   *
   * The returned link is single-use and lives two minutes. Open it in a NEW
   * TAB — never fetch it. Fetching it would pull the Zoom host credential into
   * this app's memory and network log, which is precisely what the redirect on
   * the far side exists to prevent.
   */
  async getStartTicket(meetingId) {
    const { data } = await api.post(`/zoom-poc/meetings/${meetingId}/start-ticket`);
    return data;
  },

  /* ── The learner portal. A different application, not a filtered view. ──
   *
   * These two hit /zoom-poc/me/*, which is gated on holding the learner role
   * rather than on a permission — attending the class you are on is not a
   * privilege an administrator grants. Staff calling them get a 403, and that
   * is correct: they read the same classes through the staff screen, which
   * answers an entirely different set of questions.
   */

  /** Every class this learner may attend. */
  async listMyMeetings() {
    const { data } = await api.get("/zoom-poc/me/meetings");
    return data;
  },

  /**
   * The learner's join link.
   *
   * ⚠️ POLL THIS WHILE THE GATE IS OPEN — DO NOT CACHE THE ANSWER. If the
   * instructor's reserved account is still running an overrunning class, the
   * class is re-allocated onto a different licence at Start, which creates a
   * NEW Zoom meeting and deletes the old one. A learner holding the old link
   * gets "this meeting does not exist"; a learner who re-fetches gets the live
   * one within a tick.
   *
   * The same rule as a constraint: never email or calendar-embed a link that
   * re-allocation can invalidate.
   */
  async getJoinUrl(meetingId) {
    const { data } = await api.get(`/zoom-poc/me/meetings/${meetingId}/join`);
    return data;
  },
};

export default ZoomPocService;
