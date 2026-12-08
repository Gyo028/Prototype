import { PageHeader } from '@/components/dashboard/ui';

/** A page header with nothing under it yet: the dashboards until the business overview is built. */
export default function ComingSoon({ title, description }: { title: string; description: string }) {
    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <PageHeader title={title} description={description} />
        </div>
    );
}
