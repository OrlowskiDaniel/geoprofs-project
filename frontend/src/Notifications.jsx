import { useEffect, useState } from "react";
import { api } from "./api/client";

export default function Notifications() {
  const [notifications, setNotifications] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busyId, setBusyId] = useState(null);

  useEffect(() => {
    let active = true;

    async function loadNotifications() {
      try {
        const data = await api.getNotifications();
        if (!Array.isArray(data)) throw new Error("Invalid response");

        if (active) {
          setNotifications(data);
          setError("");
        }
      } catch {
        if (active) setError("Could not load notifications.");
      } finally {
        if (active) setLoading(false);
      }
    }

    loadNotifications();
    const timer = setInterval(loadNotifications, 15000);

    return () => {
      active = false;
      clearInterval(timer);
    };
  }, []);

  async function markAsRead(id) {
    setBusyId(id);
    try {
      await api.markNotificationRead(id);
      setNotifications((current) =>
        current.map((item) =>
          item.id === id ? { ...item, is_read: true } : item
        )
      );
    } catch {
      setError("Could not mark the notification as read.");
    } finally {
      setBusyId(null);
    }
  }

  return (
    <main className="min-h-[calc(100svh-80px)] bg-[#f7f5ff] px-5 py-10">
      <div className="mx-auto max-w-3xl">
        <h1 className="text-4xl font-semibold text-[#6335d1]">
          Notifications
        </h1>
        <p className="mt-3 text-gray-600">
          Updates about your leave requests appear here automatically.
        </p>

        {error && (
          <p role="alert" className="mt-6 text-red-700">{error}</p>
        )}

        {loading ? (
          <p className="mt-6">Loading notifications...</p>
        ) : notifications.length === 0 ? (
          <p className="mt-6 rounded-xl bg-white p-6">
            No notifications yet.
          </p>
        ) : (
          <ul className="mt-6 space-y-4">
            {notifications.map((item) => (
              <li
                key={item.id}
                className="rounded-xl border border-purple-100 bg-white p-5 shadow-sm"
              >
                <div className="flex flex-wrap items-start justify-between gap-4">
                  <div>
                    <p className="font-semibold text-[#6335d1]">
                      {item.notification_type?.name ?? "Leave request update"}
                      {!item.is_read && " · New"}
                    </p>
                    <p className="mt-2">{item.message}</p>
                    <p className="mt-2 text-sm text-gray-600">
                      Request #{item.leave_request_id}
                      {item.leave_request?.start_date &&
                        ` · ${item.leave_request.start_date} – ${item.leave_request.end_date}`}
                    </p>
                  </div>

                  {!item.is_read && (
                    <button
                      type="button"
                      onClick={() => markAsRead(item.id)}
                      disabled={busyId !== null}
                      className="rounded-lg bg-[#6335d1] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                    >
                      {busyId === item.id ? "Saving..." : "Mark as read"}
                    </button>
                  )}
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>
    </main>
  );
}