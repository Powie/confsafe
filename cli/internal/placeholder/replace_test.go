package placeholder

import (
	"reflect"
	"testing"
)

func TestReplace(t *testing.T) {
	values := map[string]string{"ADMIN_PASS": "admin123", "URL": "##ADMIN_PASS##"}

	got, unresolved := Replace("PASS=##ADMIN_PASS##\nURL=##URL##\nA=##USER##\nB=##USER##\nC=#NOT#\nD=##bad name##", values)

	// Values are inserted literally and not scanned again.
	want := "PASS=admin123\nURL=##ADMIN_PASS##\nA=##USER##\nB=##USER##\nC=#NOT#\nD=##bad name##"
	if got != want {
		t.Fatalf("got %q, want %q", got, want)
	}
	if !reflect.DeepEqual(unresolved, []string{"USER"}) {
		t.Fatalf("got unresolved %v", unresolved)
	}
}
