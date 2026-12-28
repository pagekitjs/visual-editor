import type { PropertyField } from '@pagekitjs/types';
import type {
    DynamicSourceCategory,
    DynamicSourceItem,
    DynamicSourceRef,
} from '../../../types';

export type ListItemRecord = Record<string, unknown>;

export type ListFieldValue = ListItemRecord[] | DynamicSourceRef;

export interface NormalizedDynamicSourceConfig {
    allow: boolean;
    kind?: string;
    categories?: string[];
}

export interface NormalizedDynamicSourceCategory extends DynamicSourceCategory {
    id: string;
    label: string;
    icon: string;
    items: DynamicSourceItem[];
}

export type ListSubfieldDefinition = PropertyField & Record<string, unknown>;
