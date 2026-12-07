// Package output writes files safely.
package output

import (
	"errors"
	"fmt"
	"os"
	"path/filepath"
)

// FileMode is applied to written files on Unix; Windows ignores it.
const FileMode os.FileMode = 0o600

// WriteAtomic writes data to a temporary file next to path and renames it
// over path, so readers never see a half-written file. The target directory
// must exist and path must not be a directory.
func WriteAtomic(path string, data []byte) (err error) {
	if info, statErr := os.Stat(path); statErr == nil && info.IsDir() {
		return fmt.Errorf("%s is a directory", path)
	} else if statErr != nil && !errors.Is(statErr, os.ErrNotExist) {
		return statErr
	}

	dir := filepath.Dir(path)
	if info, statErr := os.Stat(dir); statErr != nil || !info.IsDir() {
		return fmt.Errorf("directory %s does not exist", dir)
	}

	temp, err := os.CreateTemp(dir, ".confsafe-*")
	if err != nil {
		return err
	}
	tempName := temp.Name()

	defer func() {
		if err != nil {
			temp.Close()
			os.Remove(tempName)
		}
	}()

	// Restrict permissions before any content is written.
	if err = temp.Chmod(FileMode); err != nil && !isUnsupported(err) {
		return err
	}
	if _, err = temp.Write(data); err != nil {
		return err
	}
	if err = temp.Sync(); err != nil {
		return err
	}
	if err = temp.Close(); err != nil {
		return err
	}

	return os.Rename(tempName, path)
}
