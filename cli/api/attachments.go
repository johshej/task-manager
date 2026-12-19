package api

import (
	"bytes"
	"encoding/json"
	"fmt"
	"io"
	"mime/multipart"
	"net/http"
	"os"
	"path/filepath"
	"strings"
	"time"
)

// ── Attachments ───────────────────────────────────────────────────────────────
// Files attached to an epic, a feature or a task. kind is "epics", "features" or "tasks".

func (c *Client) ListAttachments(kind, id string) ([]map[string]any, error) {
	data, err := c.do("GET", kind+"/"+id+"/attachments", nil, nil)
	if err != nil {
		return nil, err
	}
	return toSlice(data)
}

func (c *Client) GetAttachment(id string) (map[string]any, error) {
	return c.object("GET", "attachments/"+id, nil)
}

func (c *Client) DeleteAttachment(id string) error {
	_, err := c.do("DELETE", "attachments/"+id, nil, nil)
	return err
}

// UploadAttachment attaches the local file at filePath.
func (c *Client) UploadAttachment(kind, id, filePath string) (map[string]any, error) {
	file, err := os.Open(filePath)
	if err != nil {
		return nil, err
	}
	defer file.Close()

	var body bytes.Buffer
	writer := multipart.NewWriter(&body)
	part, err := writer.CreateFormFile("file", filepath.Base(filePath))
	if err != nil {
		return nil, err
	}
	if _, err := io.Copy(part, file); err != nil {
		return nil, err
	}
	if err := writer.Close(); err != nil {
		return nil, err
	}

	req, err := http.NewRequest("POST", c.baseURL+"/"+kind+"/"+id+"/attachments", &body)
	if err != nil {
		return nil, err
	}
	req.Header.Set("Authorization", "Bearer "+c.token)
	req.Header.Set("Accept", "application/json")
	req.Header.Set("Content-Type", writer.FormDataContentType())

	resp, err := (&http.Client{Timeout: 5 * time.Minute}).Do(req)
	if err != nil {
		return nil, err
	}
	defer resp.Body.Close()

	respBody, err := io.ReadAll(resp.Body)
	if err != nil {
		return nil, err
	}
	var result map[string]any
	if err := json.Unmarshal(respBody, &result); err != nil {
		return nil, fmt.Errorf("failed to parse response: %w", err)
	}
	if resp.StatusCode >= 400 {
		return nil, &APIError{Status: resp.StatusCode, Message: errorMessage(result)}
	}
	return toMap(result["data"])
}

// DownloadAttachment saves an attachment in directory and returns the path of the file.
func (c *Client) DownloadAttachment(id, directory string) (string, error) {
	info, err := c.GetAttachment(id)
	if err != nil {
		return "", err
	}
	name := filepath.Base(strings.ReplaceAll(fmt.Sprint(info["name"]), "\\", "/"))
	if name == "" || name == "." || name == "/" {
		name = "attachment"
	}

	req, err := http.NewRequest("GET", c.baseURL+"/attachments/"+id+"/download", nil)
	if err != nil {
		return "", err
	}
	req.Header.Set("Authorization", "Bearer "+c.token)

	resp, err := (&http.Client{Timeout: 5 * time.Minute}).Do(req)
	if err != nil {
		return "", err
	}
	defer resp.Body.Close()
	if resp.StatusCode >= 400 {
		respBody, _ := io.ReadAll(io.LimitReader(resp.Body, 500))
		return "", &APIError{Status: resp.StatusCode, Message: strings.TrimSpace(string(respBody))}
	}

	if err := os.MkdirAll(directory, 0o755); err != nil {
		return "", err
	}
	target := filepath.Join(directory, name)
	out, err := os.Create(target)
	if err != nil {
		return "", err
	}
	defer out.Close()
	if _, err := io.Copy(out, resp.Body); err != nil {
		return "", err
	}
	return target, nil
}

func errorMessage(result map[string]any) string {
	if m, ok := result["message"].(string); ok {
		return m
	}
	return "request failed"
}
