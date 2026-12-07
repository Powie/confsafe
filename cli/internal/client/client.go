// Package client talks to the read-only CONFSAFE API.
package client

import (
	"context"
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"strconv"
	"strings"
	"time"
)

// Client calls the CONFSAFE API with a bearer token.
type Client struct {
	BaseURL   string
	Token     string
	UserAgent string
	HTTP      *http.Client
}

// New returns a client with a sensible timeout.
func New(baseURL, token, userAgent string) *Client {
	return &Client{
		BaseURL:   strings.TrimRight(baseURL, "/"),
		Token:     token,
		UserAgent: userAgent,
		HTTP:      &http.Client{Timeout: 30 * time.Second},
	}
}

// Object is one object version as returned by GET /api/v1/objects/{address}.
type Object struct {
	Address        string  `json:"address"`
	Organization   string  `json:"organization"`
	Project        string  `json:"project"`
	Environment    *string `json:"environment"`
	Scope          string  `json:"scope"`
	Name           string  `json:"name"`
	Type           string  `json:"type"`
	Version        int     `json:"version"`
	CurrentVersion int     `json:"current_version"`
	Encoding       string  `json:"encoding"`
	Content        string  `json:"content"`
	Filename       *string `json:"filename"`
	// Values holds the KEY=VALUE pairs of a parameter or secret list (nil for other types).
	Values map[string]string `json:"values"`
}

// Bytes returns the decoded content.
func (o *Object) Bytes() ([]byte, error) {
	if o.Encoding == "base64" {
		return base64.StdEncoding.DecodeString(o.Content)
	}

	return []byte(o.Content), nil
}

// Skipped is a value left out of Values because it is not usable.
type Skipped struct {
	Name   string `json:"name"`
	Reason string `json:"reason"`
}

// Values are the merged secrets and parameters of a project environment.
type Values struct {
	Organization string            `json:"organization"`
	Project      string            `json:"project"`
	Environment  *string           `json:"environment"`
	Values       map[string]string `json:"values"`
	Skipped      []Skipped         `json:"skipped"`
}

// APIError is an error response from the server, e.g. code "object_expired".
type APIError struct {
	Status  int
	Code    string
	Message string
}

func (e *APIError) Error() string {
	if e.Code == "" {
		return fmt.Sprintf("server responded with HTTP %d", e.Status)
	}

	return fmt.Sprintf("%s (%s)", e.Message, e.Code)
}

// TransportError means the server could not be reached or answered unusably.
type TransportError struct {
	Err error
}

func (e *TransportError) Error() string { return e.Err.Error() }

func (e *TransportError) Unwrap() error { return e.Err }

// Object fetches one object. env and version are optional (empty / 0).
func (c *Client) Object(ctx context.Context, address, env string, version int) (*Object, error) {
	query := url.Values{}
	if env != "" {
		query.Set("env", env)
	}
	if version > 0 {
		query.Set("version", strconv.Itoa(version))
	}

	var object Object
	if err := c.get(ctx, "objects/"+url.PathEscape(address), query, &object); err != nil {
		return nil, err
	}

	return &object, nil
}

// Values fetches the merged values used for placeholder replacement.
func (c *Client) Values(ctx context.Context, project, env string) (*Values, error) {
	query := url.Values{}
	if env != "" {
		query.Set("env", env)
	}

	var values Values
	if err := c.get(ctx, "projects/"+url.PathEscape(project)+"/values", query, &values); err != nil {
		return nil, err
	}

	return &values, nil
}

func (c *Client) get(ctx context.Context, path string, query url.Values, target any) error {
	endpoint := c.BaseURL + "/api/v1/" + path
	if len(query) > 0 {
		endpoint += "?" + query.Encode()
	}

	request, err := http.NewRequestWithContext(ctx, http.MethodGet, endpoint, nil)
	if err != nil {
		return &TransportError{Err: fmt.Errorf("invalid server URL: %w", err)}
	}
	request.Header.Set("Authorization", "Bearer "+c.Token)
	request.Header.Set("Accept", "application/json")
	request.Header.Set("User-Agent", c.UserAgent)

	response, err := c.HTTP.Do(request)
	if err != nil {
		// The URL error contains no token; the token is only sent as a header.
		return &TransportError{Err: err}
	}
	defer response.Body.Close()

	body, err := io.ReadAll(io.LimitReader(response.Body, 64<<20))
	if err != nil {
		return &TransportError{Err: fmt.Errorf("reading response: %w", err)}
	}

	if response.StatusCode >= 400 {
		return parseError(response.StatusCode, body)
	}

	if err := json.Unmarshal(body, target); err != nil {
		return &TransportError{Err: errors.New("server returned an unexpected response (is the URL a CONFSAFE server?)")}
	}

	return nil
}

func parseError(status int, body []byte) error {
	var payload struct {
		Error struct {
			Code    string `json:"code"`
			Message string `json:"message"`
		} `json:"error"`
	}

	if json.Unmarshal(body, &payload) == nil && payload.Error.Code != "" {
		return &APIError{Status: status, Code: payload.Error.Code, Message: payload.Error.Message}
	}

	if status == http.StatusTooManyRequests || status >= 500 {
		return &TransportError{Err: fmt.Errorf("server responded with HTTP %d", status)}
	}

	return &APIError{Status: status}
}
