/** A message the server wrote for people to read. */
export type Notice = {
    severity: 'info' | 'warning' | 'critical';
    title: string;
    message: string;
};

/** An outside system that delivers data and whether it still does, as App\Support\DataSource sends it. */
export type DataSource = {
    id: string;
    name: string;
    url: string | null;
    contact: { name: string; email: string | null; phone: string | null } | null;
    updated_at: string | null;
    outdated_after_seconds: number;
    status: 'pending' | 'ok' | 'outdated';
    notice: Notice | null;
};
