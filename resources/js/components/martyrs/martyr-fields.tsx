import type { ReactNode } from 'react';
import { AgentSection } from './agent-section';
import { DeceasedSection } from './deceased-section';
import { FamilySection } from './family-section';
import { hasFamily } from './form-values';
import { HousingSection } from './housing-section';
import { OrgSection } from './org-section';
import type { MartyrFormApi } from './types';

/** The one set of field sections of a martyr record, for the family's form and the staff form alike. */
export function MartyrFields({
    api,
    identity,
}: {
    api: MartyrFormApi;
    identity: ReactNode;
}) {
    return (
        <>
            <DeceasedSection api={api} identity={identity} />
            {hasFamily(api.values) && <FamilySection api={api} />}
            <OrgSection api={api} />
            <AgentSection api={api} />
            <HousingSection api={api} />
        </>
    );
}
