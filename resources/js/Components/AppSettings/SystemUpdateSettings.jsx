"use client"

import { useState, useEffect } from "react"
import { Upload, Download, FileText, AlertCircle, CheckCircle2, Loader2, X, AlertTriangle } from "lucide-react"
import { motion } from "framer-motion"
import PremiumSettingsCard from "@/Components/UI/PremiumSettingsCard"
import {Modal} from "@/Components/UI/Modal"
import useTranslate from "@/hooks/useTranslate"
import { router } from "@inertiajs/react"
import { route } from "ziggy-js"

function UpdateWarningCard({ warnings = [] }) {
  const t = useTranslate()

  if (!warnings || warnings.length === 0) {
    return null
  }

  return (
    <div className="mb-6 rounded-lg border border-amber-200/70 dark:border-amber-900/30 bg-amber-50/50 dark:bg-amber-950/20 p-5">
      <div className="flex items-start gap-3 mb-4">
        <div className="flex-shrink-0 w-9 h-9 rounded-lg bg-amber-100 dark:bg-amber-900/40 flex items-center justify-center">
          <AlertTriangle className="w-5 h-5 text-amber-600 dark:text-amber-500" strokeWidth={2} />
        </div>
        <div>
          <h3 className="text-base font-semibold text-amber-900 dark:text-amber-100">{t("Update Instructions")}</h3>
          <p className="text-sm text-amber-700 dark:text-amber-300/90 mt-0.5">
            {t("Please follow these instructions before proceeding")}
          </p>
        </div>
      </div>

      <div className="space-y-2.5 ml-12">
        {warnings.map((warning, index) => (
          <div key={index} className="flex items-start gap-2.5">
            <div className="flex-shrink-0 w-1.5 h-1.5 rounded-full bg-amber-500 dark:bg-amber-600 mt-2" />
            <p className="text-sm text-amber-800 dark:text-amber-200/90 leading-relaxed">{warning}</p>
          </div>
        ))}
      </div>
    </div>
  )
}

function StatusMessage({ type, message }) {
  const statusConfig = {
    checking: {
      bgClass: "bg-blue-50/50 dark:bg-blue-950/10 border-blue-200/60 dark:border-blue-900/40",
      iconBgClass: "bg-blue-100/80 dark:bg-blue-900/20",
      textClass: "text-blue-900 dark:text-blue-100",
      icon: <Loader2 className="w-4 h-4 animate-spin text-blue-600 dark:text-blue-400" />,
    },
    available: {
      bgClass: "bg-green-50/50 dark:bg-green-950/10 border-green-200/60 dark:border-green-900/40",
      iconBgClass: "bg-green-100/80 dark:bg-green-900/20",
      textClass: "text-green-900 dark:text-green-100",
      icon: <CheckCircle2 className="w-4 h-4 text-green-600 dark:text-green-400" />,
    },
    error: {
      bgClass: "bg-red-50/50 dark:bg-red-950/10 border-red-200/60 dark:border-red-900/40",
      iconBgClass: "bg-red-100/80 dark:bg-red-900/20",
      textClass: "text-red-900 dark:text-red-100",
      icon: <AlertCircle className="w-4 h-4 text-red-600 dark:text-red-400" />,
    },
    none: {
      bgClass: "bg-muted/30 border-border/60",
      iconBgClass: "bg-muted/60",
      textClass: "text-foreground",
      icon: <CheckCircle2 className="w-4 h-4 text-muted-foreground" />,
    },
  }

  const config = statusConfig[type] || statusConfig.none

  return (
    <div className={`flex items-center gap-3.5 px-4 py-3.5 rounded-xl border ${config.bgClass}`}>
      <div className={`flex-shrink-0 w-9 h-9 rounded-full flex items-center justify-center ${config.iconBgClass}`}>
        {config.icon}
      </div>
      <span className={`text-sm font-medium ${config.textClass}`}>{message}</span>
    </div>
  )
}

function UpdateCard({ update, isInstalling, installingVersion, onInstall, onShowChangelog }) {
  return (
    <div
      className={`bg-card border rounded-xl overflow-hidden transition-all duration-200 ${
        update.isNext ? "border-primary/30 shadow-sm" : "border-border/60"
      }`}
    >
      <div className="flex flex-col lg:flex-row">
        <div className="flex-1 p-5">
          <div className="flex items-center gap-3 mb-2.5">
            <h3 className="text-xl font-bold text-foreground">v{update.version}</h3>
            {update.isNext && (
              <span className="px-2.5 py-0.5 bg-primary/10 text-primary text-xs font-medium rounded-full border border-primary/20">
                Next Update
              </span>
            )}
          </div>
          <p className="text-xs text-muted-foreground font-medium mb-2.5">Released {update.release_date}</p>
          {!update.isNext && (
            <div className="flex items-start gap-2 text-amber-700 dark:text-amber-400 bg-amber-50/50 dark:bg-amber-950/10 px-3 py-2 rounded-lg border border-amber-200/60 dark:border-amber-900/40">
              <AlertCircle className="w-3.5 h-3.5 flex-shrink-0 mt-0.5" />
              <p className="text-xs font-medium leading-relaxed">Update to previous versions first</p>
            </div>
          )}
        </div>

        <div className="flex items-center gap-2.5 p-5 border-t lg:border-t-0 lg:border-l border-border/60 bg-muted/10">
          <motion.button
            whileHover={{ scale: 1.02 }}
            whileTap={{ scale: 0.98 }}
            onClick={() => onInstall(update.version)}
            disabled={!update.isNext || isInstalling}
            className="px-4 py-2.5 bg-gradient-to-r from-blue-500 to-purple-600 text-white rounded-lg text-sm font-medium hover:shadow-lg transition-all duration-200 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center gap-2.5"
          >
            {isInstalling && installingVersion === update.version ? (
              <>
                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                <span>Installing</span>
              </>
            ) : (
              <>
                <Download className="w-3.5 h-3.5" />
                <span>Install</span>
              </>
            )}
          </motion.button>
          <button
            onClick={() => onShowChangelog(update.changelog)}
            className="px-4 py-2.5 border border-border/60 text-foreground bg-background rounded-lg text-sm font-medium hover:bg-muted/50 transition-all duration-200 flex items-center justify-center gap-2"
          >
            <FileText className="w-3.5 h-3.5" />
            <span>Changelog</span>
          </button>
        </div>
      </div>
    </div>
  )
}


export default function SystemUpdateSettings({ settingConfig, currentVersion = "1.0" }) {
  const t = useTranslate()

  const [activeTab, setActiveTab] = useState("manual-update")
  const [uploadFile, setUploadFile] = useState(null)
  const [fileName, setFileName] = useState("")
  const [isUploading, setIsUploading] = useState(false)

  const [updateStatus, setUpdateStatus] = useState({ type: "", message: "" })
  const [availableUpdates, setAvailableUpdates] = useState([])
  const [isCheckingUpdates, setIsCheckingUpdates] = useState(false)
  const [showUpdateList, setShowUpdateList] = useState(false)
  const [isInstalling, setIsInstalling] = useState(false)
  const [installingVersion, setInstallingVersion] = useState(null)

  const [showModal, setShowModal] = useState(false)
  const [changelogContent, setChangelogContent] = useState("")

  const warnings = settingConfig?.system_update?.warnings || []

  const compareVersions = (v1, v2) => {
    const v1Parts = v1.split(".").map(Number)
    const v2Parts = v2.split(".").map(Number)
    const maxLength = Math.max(v1Parts.length, v2Parts.length)

    for (let i = 0; i < maxLength; i++) {
      const part1 = v1Parts[i] || 0
      const part2 = v2Parts[i] || 0
      if (part1 < part2) return -1
      if (part1 > part2) return 1
    }
    return 0
  }

  useEffect(() => {
    if (activeTab === "click-update") {
      checkForUpdates()
    }
  }, [activeTab])

  const checkForUpdates = async () => {
    setIsCheckingUpdates(true)
    setUpdateStatus({ type: "checking", message: "Checking for updates..." })
    setShowUpdateList(false)
    setAvailableUpdates([])

    try {
      const response = await fetch(route("user.system.check.update"), {
        headers: {
          "X-Requested-With": "XMLHttpRequest",
          Accept: "application/json",
        },
      })

      const data = await response.json()

      if (data.success && Array.isArray(data.data) && data.data.length > 0) {
        const sortedUpdates = data.data.sort((a, b) => compareVersions(a.version, b.version))

        let nextVersion = null
        for (const update of sortedUpdates) {
          if (compareVersions(update.version, currentVersion) > 0) {
            nextVersion = update.version
            break
          }
        }

        setAvailableUpdates(
          sortedUpdates.map((update) => ({
            ...update,
            isNext: update.version === nextVersion,
          })),
        )

        setUpdateStatus({
          type: "available",
          message: `${data.data.length} updates available`,
        })
        setShowUpdateList(true)
      } else {
        setUpdateStatus({
          type: "none",
          message: "Your software is up to date",
        })
      }
    } catch (error) {
      console.error("Update check failed:", error)
      setUpdateStatus({
        type: "error",
        message: "Error checking for updates. Please try again later.",
      })
    } finally {
      setIsCheckingUpdates(false)
    }
  }

  const downloadAndInstallUpdate = (version) => {
    setIsInstalling(true)
    setInstallingVersion(version)
    setUpdateStatus({
      type: "checking",
      message: `Installing update ${version}...`,
    })

    router.post(
      route("user.system.install.update"),
      { version },
      {
        onSuccess: () => {
          setUpdateStatus({
            type: "available",
            message: "Update installed successfully! Refreshing...",
          })
          setTimeout(() => {
            window.location.reload()
          }, 2000)
        },
        onError: (errors) => {
          console.error(errors)
          setUpdateStatus({
            type: "error",
            message: "Installation failed. Please check the logs.",
          })
        },
        onFinish: () => {
          setIsInstalling(false)
          setInstallingVersion(null)
        },
      },
    )
  }

  const handleFileChange = (e) => {
    const file = e.target.files?.[0]
    if (file) {
      setUploadFile(file)
      setFileName(file.name)
    }
  }

  const handleManualUpdate = (e) => {
    e.preventDefault()

    if (!uploadFile) return

    setIsUploading(true)

    const formData = new FormData()
    formData.append("updateFile", uploadFile)

    router.post(route("user.system.update"), formData, {
      forceFormData: true,
      onFinish: () => {
        setIsUploading(false)
        window.location.reload()
      } ,
      onError: (errors) => console.error(errors),
    })
  }

  const showChangelog = (changelog) => {
    setChangelogContent(changelog)
    setShowModal(true)
  }

  return (
    <PremiumSettingsCard
      title="System Update"
      description="Manage your system updates with ease"
      icon={
        <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={1.5}
            d="M12 4v8m0 0l3-3m-3 3l-3-3M4 14v4a2 2 0 002 2h12a2 2 0 002-2v-4"
          />
          <rect x="4" y="4" width="16" height="16" rx="2" ry="2" strokeWidth={1.5} stroke="currentColor" />
        </svg>
      }
    >
      <div className="w-full">
        <UpdateWarningCard warnings={warnings} />

        <div className="flex gap-1 p-1 bg-gray-100 dark:bg-zinc-800/50 rounded-lg mb-6">
          <button
            onClick={() => setActiveTab("manual-update")}
            className={`flex-1 px-4 py-2.5 text-sm font-medium rounded-md transition-all duration-200 ${
              activeTab === "manual-update"
                ? "bg-white dark:bg-zinc-900 text-gray-900 dark:text-white shadow-sm"
                : "text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white"
            }`}
          >
            {t("Manual Update")}
          </button>
          <button
            onClick={() => setActiveTab("click-update")}
            className={`flex-1 px-4 py-2.5 text-sm font-medium rounded-md transition-all duration-200 ${
              activeTab === "click-update"
                ? "bg-white dark:bg-zinc-900 text-gray-900 dark:text-white shadow-sm"
                : "text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white"
            }`}
          >
            Click & Update
          </button>
        </div>

        {activeTab === "manual-update" && (
          <div className="space-y-5">
            <div className="relative overflow-hidden bg-gradient-to-br from-primary/8 via-primary/5 to-transparent border border-primary/20 rounded-2xl p-6">
              <div className="relative z-10 text-center">
                <p className="text-xs font-medium text-primary/80 uppercase tracking-wider mb-2">Current Version</p>
                <h3 className="text-3xl font-bold text-foreground mb-1.5">v{currentVersion}</h3>
                <p className="text-xs text-muted-foreground">
                  {new Date().toLocaleDateString("en-US", {
                    year: "numeric",
                    month: "long",
                    day: "numeric",
                  })}
                </p>
              </div>
              <div className="absolute top-0 right-0 w-32 h-32 bg-primary/5 rounded-full blur-3xl" />
              <div className="absolute bottom-0 left-0 w-24 h-24 bg-primary/5 rounded-full blur-2xl" />
            </div>

            <form onSubmit={handleManualUpdate} className="space-y-4">
              <label
                htmlFor="update-file"
                className="relative flex flex-col items-center justify-center w-full h-44 border-2 border-dashed border-border/60 rounded-xl cursor-pointer bg-muted/20 hover:bg-muted/30 hover:border-primary/40 transition-all duration-300 group overflow-hidden"
              >
                <input
                  name="updateFile"
                  hidden
                  accept=".zip"
                  type="file"
                  id="update-file"
                  onChange={handleFileChange}
                />
                <div className="relative z-10 flex flex-col items-center justify-center gap-2.5">
                  <div className="w-14 h-14 rounded-full bg-primary/10 flex items-center justify-center group-hover:bg-primary/15 group-hover:scale-105 transition-all duration-300">
                    <Upload className="w-7 h-7 text-primary" />
                  </div>
                  <div className="text-center px-4">
                    <p className="text-sm font-medium text-foreground mb-0.5">
                      {fileName || "Click to upload update file"}
                    </p>
                    <p className="text-xs text-muted-foreground">ZIP files only • Maximum 100MB</p>
                  </div>
                </div>
                <div className="absolute inset-0 bg-gradient-to-br from-primary/5 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300" />
              </label>

              <motion.button
                whileHover={{ scale: 1.02 }}
                whileTap={{ scale: 0.98 }}
                type="submit"
                disabled={!uploadFile || isUploading}
                className="w-full px-6 py-3 bg-gradient-to-r from-blue-500 to-purple-600 text-white rounded-lg font-medium hover:shadow-lg transition-all disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center gap-2.5"
              >
                {isUploading ? (
                  <>
                    <Loader2 className="w-4 h-4 animate-spin" />
                    <span>Updating System...</span>
                  </>
                ) : (
                  <span>Update Now</span>
                )}
              </motion.button>
            </form>
          </div>
        )}

        {activeTab === "click-update" && (
          <div className="space-y-5">
            {updateStatus.message && <StatusMessage type={updateStatus.type} message={updateStatus.message} />}

            {showUpdateList && (
              <div className="space-y-3.5">
                {availableUpdates.map((update) => (
                  <UpdateCard
                    key={update.version}
                    update={update}
                    isInstalling={isInstalling}
                    installingVersion={installingVersion}
                    onInstall={downloadAndInstallUpdate}
                    onShowChangelog={showChangelog}
                  />
                ))}
              </div>
            )}
          </div>
        )}
      </div>

      <Modal isOpen={showModal} onClose={() => setShowModal(false)} title="Changelog" showSubmit={false} size="2xl">
        <div
          className="text-sm text-foreground leading-relaxed prose prose-sm dark:prose-invert max-w-none"
          dangerouslySetInnerHTML={{ __html: changelogContent }}
        />
      </Modal>
    </PremiumSettingsCard>
  )
}
