import { ListTable, Td, Th } from '@/components/list-table';
import { MobileList } from '@/components/mobile-list';
import { Badge } from '@/components/ui/badge';
import type { ImportSender } from '@/lib/case-study-import';

const KIND_LABELS: Record<ImportSender['kind'], string> = {
    committee: 'لجنة',
    other: 'جهة أخرى',
};

const TYPO_HINT =
    'اسم اللجنة المكتوب بخطأ يُحفظ جهة أخرى، فراجع ما وُصف بجهة أخرى.';

/** A committee is linked to its record; any other text stays as typed, so a typo in a committee's name shows here. */
function KindBadge({ kind }: { kind: ImportSender['kind'] }) {
    return (
        <Badge variant={kind === 'committee' ? 'success' : 'neutral'}>
            {KIND_LABELS[kind]}
        </Badge>
    );
}

function SenderCard({ sender }: { sender: ImportSender }) {
    return (
        <li className="flex items-center justify-between gap-3 rounded-xl border p-4 text-sm">
            <span className="min-w-0 break-words">
                <span className="font-bold">الصف {sender.row}</span>
                {' - '}
                {sender.name}
            </span>
            <KindBadge kind={sender.kind} />
        </li>
    );
}

/** The sender of each row and how the file was understood: a table from md up, cards on a phone. */
export function ImportSenders({ senders }: { senders: ImportSender[] }) {
    if (senders.length === 0) {
        return null;
    }

    const committees = senders.filter((s) => s.kind === 'committee').length;
    const summary = `${committees} صف بجهة هي لجنة، و${senders.length - committees} صف بجهة أخرى. ${TYPO_HINT}`;

    return (
        <section className="space-y-3" aria-label="الجهات المرسلة">
            <h2 className="text-base font-bold">الجهات المرسلة</h2>
            <p className="text-sm text-muted-foreground">{summary}</p>
            <ListTable>
                <thead>
                    <tr>
                        <Th>الصف</Th>
                        <Th>الجهة المرسلة</Th>
                        <Th>كيف فُهمت</Th>
                    </tr>
                </thead>
                <tbody>
                    {senders.map((sender) => (
                        <tr key={sender.row} className="border-t">
                            <Td>{sender.row}</Td>
                            <Td>{sender.name}</Td>
                            <Td>
                                <KindBadge kind={sender.kind} />
                            </Td>
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={senders}
                renderItem={(sender) => (
                    <SenderCard key={sender.row} sender={sender} />
                )}
            />
        </section>
    );
}
