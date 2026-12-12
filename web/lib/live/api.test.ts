import { describe, expect, it } from "vitest";
import liveBackend from "./api";

describe("live backend before each module is connected", () => {
  it("fails with a clear error instead of returning data", async () => {
    await expect(liveBackend.queryContacts()).rejects.toMatchObject({ code: "unavailable", details: { problem: "client.not_connected" } });
  });

  it("has no signed-in person until the session loads", () => {
    expect(() => liveBackend.currentUser()).toThrow(/sign in/);
    expect(() => liveBackend.teamMembers()).toThrow(/sign in/);
  });
});
