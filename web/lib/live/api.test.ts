import { describe, expect, it } from "vitest";
import liveBackend from "./api";

describe("live backend before each module is connected", () => {
  it("fails with a clear error instead of returning data", async () => {
    await expect(liveBackend.listContacts()).rejects.toMatchObject({ code: "unavailable", details: { problem: "client.not_connected" } });
    expect(() => liveBackend.currentUser()).toThrow(/isn't connected to the live API yet/);
  });
});
