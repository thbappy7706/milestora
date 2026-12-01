export type NodeChecklistItem = {
    label: string;
    done: boolean;
};

export type NodeResourceRow = {
    id: number;
    title: string;
    url: string | null;
    kind: string;
    done: boolean;
};

export type NodeRow = {
    id: string;
    parent_id: string | null;
    title: string;
    description: string | null;
    depth: number;
    node_type_id: number;
    type_key: string | null;
    type_label: string | null;
    type_color: string | null;
    tracking_mode: string;
    status: string;
    progress: number;
    estimate_minutes: number | null;
    difficulty: number;
    weight: number;
    due_date: string | null;
    checklist: NodeChecklistItem[];
    resources: NodeResourceRow[];
    is_leaf: boolean;
};

export type NodeTypeOption = {
    id: number;
    key: string;
    label: string;
    color: string | null;
    default_tracking_mode: string;
};
