package cmd

import (
	"fmt"
	"path/filepath"

	"github.com/spf13/cobra"
	"task-manager-cli/output"
)

var attachmentsCmd = &cobra.Command{
	Use:               "attachments",
	Short:             "Manage the files attached to an epic, a feature or a task",
	PersistentPreRunE: requireClient,
}

// attachmentTarget is the item the files belong to: --task, --feature or --epic, otherwise the active task,
// then the active feature of the .task-manager file.
func attachmentTarget(cmd *cobra.Command) (kind, id string, err error) {
	for _, target := range []struct{ flag, kind string }{{"task", "tasks"}, {"feature", "features"}, {"epic", "epics"}} {
		if value, _ := cmd.Flags().GetString(target.flag); value != "" {
			return target.kind, value, nil
		}
	}
	if projectActiveTaskID != "" {
		return "tasks", projectActiveTaskID, nil
	}
	if projectActiveFeatureID != "" {
		return "features", projectActiveFeatureID, nil
	}
	return "", "", fmt.Errorf("give --task, --feature or --epic, or set an active task or feature (tm active set)")
}

var attachmentsListCmd = &cobra.Command{
	Use:   "list",
	Short: "List the attachments of a task, a feature or an epic",
	Example: `  tm attachments list
  tm attachments list --task abc123
  tm attachments list --epic abc123 --json`,
	Args: cobra.NoArgs,
	RunE: func(cmd *cobra.Command, args []string) error {
		kind, id, err := attachmentTarget(cmd)
		if err != nil {
			return err
		}
		attachments, err := apiClient.ListAttachments(kind, id)
		if err != nil {
			return err
		}
		output.Attachments(attachments, jsonFlag)
		return nil
	},
}

var attachmentsAddCmd = &cobra.Command{
	Use:   "add <file>...",
	Short: "Attach files (screenshots, PDFs, text, office, LibreOffice or Google documents, at most 20 MB each)",
	Example: `  tm attachments add ~/Downloads/Screenshot.png
  tm attachments add report.pdf notes.txt --task abc123
  tm attachments add design.odt --feature abc123`,
	Args: cobra.MinimumNArgs(1),
	RunE: func(cmd *cobra.Command, args []string) error {
		kind, id, err := attachmentTarget(cmd)
		if err != nil {
			return err
		}
		added := make([]map[string]any, 0, len(args))
		for _, path := range args {
			attachment, err := apiClient.UploadAttachment(kind, id, path)
			if err != nil {
				return fmt.Errorf("%s: %w", path, err)
			}
			added = append(added, attachment)
			if !jsonFlag {
				fmt.Printf("Attached %s (%s).\n", filepath.Base(path), strField(attachment, "id"))
			}
		}
		if jsonFlag {
			output.JSON(added)
		}
		return nil
	},
}

var attachmentsDownloadCmd = &cobra.Command{
	Use:   "download <attachment-id>",
	Short: "Save an attachment as a local file",
	Example: `  tm attachments download abc123
  tm attachments download abc123 --directory ~/Downloads`,
	Args: cobra.ExactArgs(1),
	RunE: func(cmd *cobra.Command, args []string) error {
		directory, _ := cmd.Flags().GetString("directory")
		if directory == "" {
			directory = "."
		}
		path, err := apiClient.DownloadAttachment(args[0], directory)
		if err != nil {
			return err
		}
		absolute, absoluteErr := filepath.Abs(path)
		if absoluteErr != nil {
			absolute = path
		}
		if jsonFlag {
			output.JSON(map[string]any{"path": absolute})
		} else {
			fmt.Println(absolute)
		}
		return nil
	},
}

var attachmentsDeleteCmd = &cobra.Command{
	Use:   "delete <attachment-id>",
	Short: "Delete an attachment and its file",
	Args:  cobra.ExactArgs(1),
	RunE: func(cmd *cobra.Command, args []string) error {
		if err := apiClient.DeleteAttachment(args[0]); err != nil {
			return err
		}
		if !jsonFlag {
			fmt.Println("Attachment deleted.")
		}
		return nil
	},
}

func init() {
	for _, command := range []*cobra.Command{attachmentsListCmd, attachmentsAddCmd} {
		command.Flags().String("task", "", "Task id (default: the active task)")
		command.Flags().String("feature", "", "Feature id (default: the active feature when there is no active task)")
		command.Flags().String("epic", "", "Epic id")
	}
	attachmentsDownloadCmd.Flags().String("directory", "", "Directory to save the file in (default: the current directory)")

	attachmentsCmd.AddCommand(attachmentsListCmd, attachmentsAddCmd, attachmentsDownloadCmd, attachmentsDeleteCmd)
	rootCmd.AddCommand(attachmentsCmd)
}
