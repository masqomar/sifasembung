import AppLayout from "@/Layouts/AppLayout"
import SettingsForm from "@/Components/SettingsForm"
import useTranslate from "@/hooks/useTranslate";

export default function ProfileSettingsPage({setup_data}) {
  const breadcrumbs = [
    { label: "Home", href: route("user.home") },
    { label: "Profile Settings" },
  ]

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <SettingsForm setup_data = {setup_data} />
    </AppLayout>
  )
}