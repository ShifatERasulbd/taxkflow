import AddForm from '@/components/role/addForm';

export default function EditForm(props) {
    return (
        <AddForm
            description="Update the role: its department, who holds it, and which pages it can open."
            submitLabel="Update Role"
            submittingLabel="Updating..."
            {...props}
        />
    );
}
