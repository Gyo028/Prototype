import { Head } from '@inertiajs/react';
import ProjectFolder from '@/components/bookkeeper/project-folder';
import type { Bill, Expense, FolderProject, ReceiptRules } from '@/components/bookkeeper/types';
import BookkeeperLayout from '@/layouts/bookkeeper-layout';

type Props = {
    project: FolderProject;
    expenses: Expense[];
    bills?: Bill[];
    categories: { value: string; label: string }[];
    today: string;
    receiptRules: ReceiptRules;
};

export default function ProjectShow(props: Props) {
    return (
        <BookkeeperLayout>
            <Head title={`${props.project.code} · ${props.project.title}`} />
            <ProjectFolder {...props} />
        </BookkeeperLayout>
    );
}
