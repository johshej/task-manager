package output

import (
	"fmt"
	"strconv"
)

// Attachments prints the files attached to an epic, a feature or a task.
func Attachments(attachments []map[string]any, jsonMode bool) {
	if jsonMode {
		JSON(attachments)
		return
	}
	rows := make([][]string, 0, len(attachments))
	for _, a := range attachments {
		rows = append(rows, []string{
			str(a, "id"),
			trunc(str(a, "name"), 50),
			str(a, "mime_type"),
			fileSize(str(a, "size")),
			trunc(str(a, "uploaded_by_name"), 25),
			str(a, "created_at"),
		})
	}
	table([]string{"ID", "NAME", "TYPE", "SIZE", "UPLOADED BY", "ATTACHED"}, rows)
}

func fileSize(bytes string) string {
	n, err := strconv.ParseFloat(bytes, 64)
	if err != nil {
		return bytes
	}
	units := []string{"B", "KB", "MB", "GB"}
	i := 0
	for n >= 1024 && i < len(units)-1 {
		n /= 1024
		i++
	}
	if i == 0 {
		return fmt.Sprintf("%d %s", int(n), units[i])
	}
	return fmt.Sprintf("%.1f %s", n, units[i])
}
