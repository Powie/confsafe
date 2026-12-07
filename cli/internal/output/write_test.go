package output

import (
	"os"
	"path/filepath"
	"testing"
)

func TestWriteAtomicReplacesExistingFileAndLeavesNoTempFiles(t *testing.T) {
	dir := t.TempDir()
	target := filepath.Join(dir, "app.env")

	if err := os.WriteFile(target, []byte("old"), 0o644); err != nil {
		t.Fatal(err)
	}
	if err := WriteAtomic(target, []byte("new")); err != nil {
		t.Fatal(err)
	}

	data, _ := os.ReadFile(target)
	if string(data) != "new" {
		t.Fatalf("got %q", data)
	}

	entries, _ := os.ReadDir(dir)
	if len(entries) != 1 {
		t.Fatalf("expected only the target file, found %d entries", len(entries))
	}
}

func TestWriteAtomicRejectsDirectories(t *testing.T) {
	if err := WriteAtomic(t.TempDir(), []byte("x")); err == nil {
		t.Fatal("expected an error when the target is a directory")
	}
}
